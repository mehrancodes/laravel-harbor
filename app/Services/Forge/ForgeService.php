<?php

declare(strict_types=1);

/**
 * This file is part of Laravel Harbor.
 *
 * (c) Mehran Rasulian <mehran.rasulian@gmail.com>
 *
 *  For the full copyright and license information, please view the LICENSE
 *  file that was distributed with this source code.
 */

namespace App\Services\Forge;

use App\Actions\FormattedBranchName;
use App\Actions\GenerateDomainName;
use App\Actions\GenerateStandardizedBranchName;
use App\Services\Forge\Api\ForgeClient;
use App\Services\Forge\Data\ForgeDaemonData;
use App\Services\Forge\Data\ForgeDatabaseData;
use App\Services\Forge\Data\ForgeDatabaseUserData;
use App\Services\Forge\Data\ForgeDeploymentData;
use App\Services\Forge\Data\ForgeDomainData;
use App\Services\Forge\Data\ForgeJobData;
use App\Services\Forge\Data\ForgeSecurityRuleData;
use App\Services\Forge\Data\ForgeServerData;
use App\Services\Forge\Data\ForgeSiteCommandData;
use App\Services\Forge\Data\ForgeSiteData;
use Dotenv\Dotenv;
use Dotenv\Exception\InvalidFileException;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ForgeService
{
    /**
     * Base domain of Forge's free, Cloudflare-proxied site domains.
     */
    public const ON_FORGE_DOMAIN = 'on-forge.com';

    /**
     * Maximum length of a single DNS label.
     */
    public const DNS_LABEL_MAX_LENGTH = 63;

    /**
     * Number of hex characters in the on-forge.com suffix ("<label>-<hash>").
     */
    public const ON_FORGE_SUFFIX_LENGTH = 6;

    /**
     * The Forge server instance.
     */
    public ?ForgeServerData $server = null;

    /**
     * The Forge site instance.
     */
    public ?ForgeSiteData $site = null;

    /**
     * New database credentials for updating the site's DB environment keys.
     */
    public ?array $database = [];

    /**
     * To check weather the site is created now.
     */
    public bool $siteNewlyMade = false;

    /**
     * Whether the deployment started in this run finished. False when it failed or timed out. Null when not followed.
     */
    public ?bool $deploymentFinished = null;

    /**
     * True when the site lookup of teardown found no site.
     */
    public bool $siteNotFound = false;

    /**
     * Id of the deployment started in this run, once Forge lists it.
     */
    public int|string|null $deploymentId = null;

    /**
     * Login of the security rule made in this run. Null when no rule was made, so the login is never shown for a rule that already existed.
     *
     * @var array{username: string, password: string}|null
     */
    public ?array $securityLogin = null;

    public function __construct(public ForgeSetting $setting, public ForgeClient $client) {}

    public function setServer(ForgeServerData $server): void
    {
        $this->server = $server;
    }

    public function setSite(ForgeSiteData $site): void
    {
        $this->site = $site;
    }

    public function setDatabase(array $database): void
    {
        $this->database = $database;
    }

    public function getFormattedBranchName(): string
    {
        return FormattedBranchName::run(
            $this->setting->branch,
            $this->setting->subdomainPattern
        );
    }

    /**
     * Whether the site should use Forge's free on-forge.com domain.
     * Enabled when FORGE_DOMAIN is empty or set to "on-forge.com".
     */
    public function usesOnForgeDomain(): bool
    {
        $domain = Str::lower(trim((string) $this->setting->domain));

        return $domain === '' || $domain === self::ON_FORGE_DOMAIN;
    }

    /**
     * The site's subdomain label: SUBDOMAIN_NAME or the formatted branch name.
     */
    public function getSubdomain(): string
    {
        return $this->setting->subdomainName ?? $this->getFormattedBranchName();
    }

    public function getFormattedDomainName(): string
    {
        return GenerateDomainName::run(
            $this->usesOnForgeDomain() ? self::ON_FORGE_DOMAIN : $this->setting->domain,
            $this->getSubdomain()
        );
    }

    /**
     * The "name" sent to Forge when creating the site. On-forge sites only
     * accept the subdomain label, and always get the deterministic suffix
     * ("<label>-<hash>"); custom sites take the full domain.
     */
    public function getSiteName(): string
    {
        return $this->usesOnForgeDomain()
            ? $this->getSuffixedSubdomain()
            : $this->getFormattedDomainName();
    }

    /**
     * The on-forge.com label Harbor uses: always "<label>-<hash>".
     *
     * on-forge.com names are global across every Forge user, so a plain label such as
     * "pr-42" may belong to someone else. <hash> is the first 6 hex characters of
     * sha1("<server id>|<repository>|<label>"). Every input is stable between runs of
     * the same preview, so provision re-runs and teardown always arrive at the same
     * name (nothing random per run). The label is lowercased (Forge compares names
     * case-insensitively) and the base is truncated so the whole label stays within
     * the 63 character DNS limit.
     */
    public function getSuffixedSubdomain(): string
    {
        $label = Str::lower($this->getSubdomain());

        $hash = substr(
            sha1(implode('|', [$this->setting->server, $this->setting->repository ?? '', $label])),
            0,
            self::ON_FORGE_SUFFIX_LENGTH
        );

        $maxBaseLength = self::DNS_LABEL_MAX_LENGTH - self::ON_FORGE_SUFFIX_LENGTH - 1;
        $base = rtrim(substr($label, 0, $maxBaseLength), '-');

        return "{$base}-{$hash}";
    }

    public function getFormattedAliases(): array
    {
        if ($this->setting->aliases === null || $this->setting->aliases === '') {
            return [];
        }

        $subdomain = $this->getSubdomain();

        return collect(explode(',', $this->setting->aliases))
            ->map(fn($alias) => GenerateDomainName::run(trim($alias), $subdomain))
            ->toArray();
    }

    public function getSiteIsolationUsername(): string
    {
        if (!empty($this->setting->siteIsolationUsername)) {
            return $this->setting->siteIsolationUsername;
        }

        return GenerateStandardizedBranchName::run(
            $this->getFormattedBranchName()
        );
    }

    public function getFormattedDatabaseName(): string
    {
        if ($this->setting->dbName) {
            $dbName = FormattedBranchName::run($this->setting->dbName);
        } else {
            $dbName = $this->getFormattedBranchName();
        }

        return Str::replace('-', '_', $dbName);
    }

    public function getDeployKeyTitle(): string
    {
        // Built from the plain label (not the suffixed on-forge name). FORGE_ALIASES
        // also stay on the plain label: both live outside the global on-forge.com namespace.
        return sprintf('Preview deploy key %s', $this->getFormattedDomainName());
    }

    public function siteNginxTemplate(): string
    {
        return $this->client->getSiteNginxConfig($this->setting->server, $this->site->id);
    }

    public function updateSiteNginxTemplate(string $content): void
    {
        $this->client->updateSiteNginxConfig($this->setting->server, $this->site->id, $content);
    }

    public function createSite(string $serverId, array $payload): ForgeSiteData
    {
        $this->setSite(
            $this->waitUntilSiteIsInstalled(
                $this->client->createSite($serverId, $payload)
            )
        );

        $this->markSiteAsNewlyMade();

        return $this->site;
    }

    /**
     * Find the preview's site. In on-forge mode it matches the suffixed label
     * ("<label>-<hash>") only, the same name create uses.
     */
    public function findSite(string $serverId): ?ForgeSiteData
    {
        foreach ($this->client->listSites($serverId) as $site) {
            if ($this->siteMatches($site)) {
                return $site;
            }
        }

        return null;
    }

    /**
     * The full host name findSite looks for: the suffixed name plus on-forge.com, or the full domain.
     */
    public function getSearchedHost(): string
    {
        return $this->usesOnForgeDomain()
            ? $this->getSuffixedSubdomain().'.'.self::ON_FORGE_DOMAIN
            : $this->getFormattedDomainName();
    }

    protected function siteMatches(ForgeSiteData $site): bool
    {
        if (! $this->usesOnForgeDomain()) {
            return $site->name === $this->getFormattedDomainName();
        }

        $label = $this->getSuffixedSubdomain();

        // Forge may report an on-forge site by its label or by its full host name.
        return $site->name === $label
            || (Str::startsWith($site->name, "{$label}.") && Str::endsWith($site->name, '.'.self::ON_FORGE_DOMAIN));
    }

    public function markSiteAsNewlyMade(): void
    {
        $this->siteNewlyMade = true;
    }

    /**
     * Database credentials read from the site's .env, for sites not created in this run.
     *
     * The file is parsed with phpdotenv, the same parser Laravel uses, so quoting, comments,
     * `export` and `${VAR}` interpolation resolve the way the site sees them. Only the DB_*
     * keys used for the import are returned; an unparseable file returns an empty array.
     *
     * @return array<string, string>
     */
    public function databaseFromSiteEnvironment(): array
    {
        try {
            $values = Dotenv::parse($this->siteEnvironmentFile());
        } catch (InvalidFileException) {
            return [];
        }

        $database = [];

        foreach (['DB_USERNAME', 'DB_PASSWORD', 'DB_HOST', 'DB_PORT', 'DB_DATABASE'] as $key) {
            if (($values[$key] ?? null) !== null) {
                $database[$key] = $values[$key];
            }
        }

        return $database;
    }

    public function getSiteLink(): string
    {
        if ($this->setting->environmentUrl) {
            return $this->setting->environmentUrl;
        }

        if ($this->usesOnForgeDomain()) {
            // On-forge domains are served over HTTPS by Cloudflare.
            if (filled($this->site->url)) {
                return Str::replaceStart('http://', 'https://', $this->site->url);
            }

            $host = Str::contains($this->site->name, '.')
                ? $this->site->name
                : GenerateDomainName::run(self::ON_FORGE_DOMAIN, $this->site->name);

            return 'https://'.$host;
        }

        return ($this->setting->sslRequired ? 'https://' : 'http://') . $this->site->name;
    }

    public function siteDirectory(): string
    {
        if ($this->site->rootDirectory) {
            return $this->site->rootDirectory;
        }

        if ($this->site->directory && $this->site->webDirectory) {
            return Str::chopEnd(
                subject: $this->site->webDirectory,
                needle: $this->site->directory
            );
        }

        return '';
    }

    public function server(string $serverId): ForgeServerData
    {
        return $this->client->getServer($serverId);
    }

    public function deleteSite(): void
    {
        $this->client->deleteSite($this->setting->server, $this->site->id);
    }

    /**
     * With $waitOnDeploy, the deployment started here is followed until it ends and its result kept in
     * $deploymentFinished. A failed or timed-out deployment does not throw: Harbor finishes the other steps.
     */
    public function deploySite(bool $waitOnDeploy = false): void
    {
        $previousDeploymentId = $waitOnDeploy ? (int) $this->latestDeployment()?->id : 0;

        $this->client->deploySite($this->setting->server, $this->site->id);

        if ($waitOnDeploy) {
            $this->deploymentFinished = $this->waitForDeploymentToFinish($previousDeploymentId);
        }
    }

    /**
     * The output of the deployment that failed, or null when it cannot be fetched.
     */
    public function failedDeploymentOutput(): ?string
    {
        if ($this->deploymentId === null) {
            return null;
        }

        try {
            return $this->client->getDeploymentOutput($this->setting->server, $this->site->id, $this->deploymentId);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The site's page in the Forge dashboard: organization, server slug, site id.
     */
    public function deploymentLogLink(): string
    {
        return sprintf(
            'https://forge.laravel.com/%s/%s/%s',
            $this->setting->organization,
            $this->server?->slug ?: Str::slug((string) $this->server?->name),
            $this->site->id
        );
    }

    public function executeSiteCommand(string $command): void
    {
        $this->client->runSiteCommand($this->setting->server, $this->site->id, $command);
    }

    public function waitForSiteCommand(ForgeSiteCommandData $siteCommand): ForgeSiteCommandData
    {
        $waiter = app()->makeWith(ForgeSiteCommandWaiter::class, ['client' => $this->client]);

        return $waiter->waitFor($siteCommand);
    }

    public function siteEnvironmentFile(): string
    {
        return $this->client->getSiteEnvironment($this->setting->server, $this->site->id);
    }

    public function updateSiteEnvironmentFile(string $content): void
    {
        $this->client->updateSiteEnvironment($this->setting->server, $this->site->id, $content);
    }

    public function siteDeploymentScript(): string
    {
        return $this->client->getSiteDeploymentScript($this->setting->server, $this->site->id);
    }

    public function updateSiteDeploymentScript(string $content, ?bool $autoSource = null): void
    {
        $this->client->updateSiteDeploymentScript($this->setting->server, $this->site->id, $content, $autoSource);
    }

    public function createWebhook(string $url): void
    {
        $this->client->createWebhook($this->setting->server, $this->site->id, $url);
    }

    /**
     * @return array<int, ForgeDaemonData>
     */
    public function daemons(): array
    {
        return $this->client->listDaemons($this->setting->server);
    }

    public function createDaemon(array $payload): void
    {
        if (empty($payload['name']) && ! empty($payload['command'])) {
            $payload['name'] = Str::limit($payload['command'], 120, '');
        }

        $payload['processes'] = (int) ($payload['processes'] ?? 1);

        $this->client->createDaemon($this->setting->server, $payload);
    }

    public function deleteDaemon(string|int $daemonId): void
    {
        $this->client->deleteDaemon($this->setting->server, $daemonId);
    }

    /**
     * @return array<int, ForgeJobData>
     */
    public function jobs(): array
    {
        return $this->client->listJobs($this->setting->server);
    }

    public function createJob(array $payload): void
    {
        $this->client->createJob($this->setting->server, $payload);
    }

    public function deleteJob(string|int $jobId): void
    {
        $this->client->deleteJob($this->setting->server, $jobId);
    }

    /**
     * @return array<int, ForgeSecurityRuleData>
     */
    public function securityRules(): array
    {
        return $this->client->listSecurityRules($this->setting->server, $this->site->id);
    }

    public function createSecurityRule(array $payload): void
    {
        $this->client->createSecurityRule($this->setting->server, $this->site->id, $payload);
    }

    /**
     * @return array<int, ForgeDatabaseData>
     */
    public function databases(): array
    {
        return $this->client->listDatabases($this->setting->server);
    }

    public function createDatabase(array $payload): void
    {
        $this->client->createDatabase($this->setting->server, $payload);
    }

    public function deleteDatabase(string|int $databaseId): void
    {
        $this->client->deleteDatabase($this->setting->server, $databaseId);
    }

    /**
     * @return array<int, ForgeDatabaseUserData>
     */
    public function databaseUsers(): array
    {
        return $this->client->listDatabaseUsers($this->setting->server);
    }

    public function createDatabaseUser(array $payload): void
    {
        $this->client->createDatabaseUser($this->setting->server, $payload);
    }

    public function deleteDatabaseUser(string|int $databaseUserId): void
    {
        $this->client->deleteDatabaseUser($this->setting->server, $databaseUserId);
    }

    /**
     * @return array<int, ForgeDomainData>
     */
    public function domains(): array
    {
        return $this->client->listDomains($this->setting->server, $this->site->id);
    }

    public function createDomain(string $domain): ForgeDomainData
    {
        return $this->client->createDomain($this->setting->server, $this->site->id, $domain);
    }

    public function obtainLetsEncryptCertificate(array $domains): void
    {
        $siteDomains = $this->domains();

        foreach ($domains as $domainName) {
            $domain = collect($siteDomains)->firstWhere('name', $domainName);

            if (! $domain) {
                $domain = $this->createDomain($domainName);
            }

            $this->client->enableLetsEncrypt($this->setting->server, $this->site->id, $domain->id);
        }
    }

    /**
     * The site status stays "installed" while a deployment runs, so the deployment itself is followed:
     * the first one newer than the latest deployment seen before this deploy was triggered.
     */
    protected function waitForDeploymentToFinish(int $previousDeploymentId): bool
    {
        $timeoutAt = time() + (int) $this->setting->timeoutSeconds;

        do {
            $deployment = $this->latestDeployment();

            if ($deployment && (int) $deployment->id > $previousDeploymentId) {
                $this->deploymentId = $deployment->id;

                if ($deployment->status === 'finished') {
                    $this->setSite($this->client->getSite($this->setting->server, $this->site->id));

                    return true;
                }

                if (in_array($deployment->status, ['failed', 'failed-build', 'cancelled'], true)) {
                    return false;
                }
            }

            Sleep::for(5)->seconds();
        } while (time() <= $timeoutAt);

        return false;
    }

    /**
     * Waits until the site's latest deployment has ended (finished, failed or cancelled), or there is none.
     * Returns false when FORGE_TIMEOUT_SECONDS ran out first.
     */
    public function waitForRunningDeploymentToEnd(): bool
    {
        $timeoutAt = time() + (int) $this->setting->timeoutSeconds;

        do {
            $deployment = $this->latestDeployment();

            if (! $deployment || in_array($deployment->status, ['finished', 'failed', 'failed-build', 'cancelled'], true)) {
                return true;
            }

            Sleep::for(5)->seconds();
        } while (time() <= $timeoutAt);

        return false;
    }

    protected function latestDeployment(): ?ForgeDeploymentData
    {
        return collect($this->client->listDeployments($this->setting->server, $this->site->id))
            ->sortByDesc(fn (ForgeDeploymentData $deployment) => (int) $deployment->id)
            ->first();
    }

    protected function waitUntilSiteIsInstalled(ForgeSiteData $site): ForgeSiteData
    {
        $startedAt = time();
        $timeoutAt = $startedAt + (int) $this->setting->timeoutSeconds;
        $readyStates = ['installed', 'deployed', 'never-deployed'];
        $failedStates = ['failed', 'removing', 'uninstalling'];

        $latestSite = $site;

        while (time() <= $timeoutAt) {
            if (in_array($latestSite->status, $readyStates, true)) {
                return $latestSite;
            }

            if (in_array($latestSite->status, $failedStates, true)) {
                throw new RuntimeException("Site provisioning failed with status [{$latestSite->status}].");
            }

            sleep(5);
            $latestSite = $this->client->getSite($this->setting->server, $site->id);
        }

        throw new RuntimeException('Timed out while waiting for site provisioning to complete.');
    }
}
