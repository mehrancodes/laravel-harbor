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

namespace App\Services\Forge\Pipeline;

use App\Actions\TextToArray;
use App\Services\Forge\Exceptions\ProvisioningException;
use App\Services\Forge\ForgeService;
use App\Traits\Outputifier;
use Closure;

class ImportDatabaseFromSql
{
    use Outputifier;

    public function __invoke(ForgeService $service, Closure $next)
    {
        if (! ($file = $service->setting->dbImportSql)) {
            return $next($service);
        }

        if (! $service->siteNewlyMade && ! $service->setting->dbImportOnDeployment) {
            return $next($service);
        }

        return $this->attemptImport($service, $next, $file);
    }

    public function attemptImport(ForgeService $service, Closure $next, string $file)
    {
        $this->information(sprintf('Importing database from %s.', $file));

        $content = $this->buildImportCommandContent($service, $file);

        $siteCommand = $service->waitForSiteCommand(
            $service->client->runSiteCommand(
                $service->setting->server,
                $service->site->id,
                $content
            )
        );

        if ($this->commandFailed($siteCommand)) {
            throw new ProvisioningException(sprintf(
                '---> Database import failed with message: %s',
                filled($siteCommand->output) ? $siteCommand->output : 'Unknown error'
            ));
        }

        if ($siteCommand->status !== 'finished') {
            throw new ProvisioningException(sprintf(
                '---> Database import did not finish (status: %s).',
                $siteCommand->status ?? 'unknown'
            ));
        }

        return $next($service);
    }

    protected function commandFailed($siteCommand): bool
    {
        if ($siteCommand->status === 'failed') {
            return true;
        }

        return $siteCommand->status === 'finished'
            && $siteCommand->exitCode !== null
            && $siteCommand->exitCode !== 0;
    }

    public function buildImportCommandContent(ForgeService $service, string $file): string
    {
        $quotedFile = escapeshellarg($file);

        $extract = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'gz' => "gunzip < {$quotedFile}",
            'zip' => "unzip -p {$quotedFile}",
            default => "cat {$quotedFile}",
        };

        $pipeline = implode(' ', [
            $extract,
            '|',
            $this->buildDatabaseConnection($service),
        ]);

        return sprintf(
            'set -o pipefail 2>/dev/null || true; test -r %s || exit 1; %s',
            $quotedFile,
            $pipeline
        );
    }

    protected function buildDatabaseConnection(ForgeService $service): string
    {
        $database = $this->resolveDatabase($service);
        $databaseType = strtolower($service->server->databaseType ?? '');

        $username = (string) ($database['DB_USERNAME'] ?? '');
        $password = (string) ($database['DB_PASSWORD'] ?? '');
        $host = filled($database['DB_HOST'] ?? null) ? (string) $database['DB_HOST'] : null;
        $port = filled($database['DB_PORT'] ?? null) ? (string) $database['DB_PORT'] : null;
        $databaseName = $service->getFormattedDatabaseName();

        if (str_contains($databaseType, 'postgres')) {
            $host ??= '127.0.0.1';
            $port ??= '5432';

            $uri = sprintf(
                'postgres://%s:%s@%s:%s/%s',
                rawurlencode($username),
                rawurlencode($password),
                $host,
                $port,
                rawurlencode($databaseName),
            );

            return 'psql '.escapeshellarg($uri);
        }

        $parts = [
            str_contains($databaseType, 'mariadb') ? 'mariadb' : 'mysql',
            '-u',
            escapeshellarg($username),
            '-p'.escapeshellarg($password),
        ];

        if ($host !== null) {
            $parts[] = '-h '.escapeshellarg($host);
        }

        if ($port !== null) {
            $parts[] = '-P '.escapeshellarg($port);
        }

        $parts[] = escapeshellarg($databaseName);

        return implode(' ', $parts);
    }

    protected function resolveDatabase(ForgeService $service): array
    {
        $database = is_array($service->database) ? $service->database : [];

        $missing = static fn (array $credentials, string $key): bool => ! isset($credentials[$key]) || $credentials[$key] === '';

        if ($missing($database, 'DB_USERNAME') || $missing($database, 'DB_PASSWORD')) {
            $environment = TextToArray::run($service->siteEnvironmentFile()) ?? [];

            foreach (['DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_HOST', 'DB_PORT'] as $key) {
                if ($missing($database, $key) && isset($environment[$key])) {
                    $database[$key] = trim((string) $environment[$key], "\"'");
                }
            }

            $service->setDatabase($database);
        }

        if ($missing($database, 'DB_USERNAME') || $missing($database, 'DB_PASSWORD')) {
            throw new ProvisioningException('---> Unable to determine database credentials for import.');
        }

        return $database;
    }
}
