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

use App\Services\Forge\Api\Exceptions\ForgeValidationException;
use App\Services\Forge\Data\ForgeSiteData;
use App\Services\Forge\ForgeService;
use App\Traits\Outputifier;
use Closure;
use Illuminate\Support\Str;

class OrCreateNewSite
{
    use Outputifier;

    public function __invoke(ForgeService $service, Closure $next)
    {
        if (is_null($service->site)) {
            $this->information('Creating a new site.');

            $site = $this->createSite($service);

            $service->setSite($site);
            $this->addAliases($service);
        }

        return $next($service);
    }

    /**
     * Create the site. on-forge.com names are global across all Forge users, so when
     * Forge answers 422 "The provided name is unavailable." we retry exactly once with
     * the deterministic fallback name "<label>-<hash>" (see ForgeService::getFallbackSubdomain()).
     */
    private function createSite(ForgeService $service): ForgeSiteData
    {
        $data = $this->gatherSiteData($service);

        try {
            return $service->createSite($service->setting->server, $data);
        } catch (ForgeValidationException $e) {
            if (! $service->usesOnForgeDomain() || ! $this->isNameUnavailable($e)) {
                throw $e;
            }

            $plain = (string) $data['name'];
            $fallback = $service->getFallbackSubdomain();

            $this->warning(sprintf(
                "---> The on-forge.com name '%s' is already taken. Retrying with the fallback name '%s'.",
                $plain,
                $fallback
            ));

            $data['name'] = $fallback;

            try {
                $site = $service->createSite($service->setting->server, $data);
            } catch (ForgeValidationException $retryException) {
                if (! $this->isNameUnavailable($retryException)) {
                    throw $retryException;
                }

                $message = sprintf(
                    "The on-forge.com name '%s' (and fallback '%s') is already taken by another Forge site. Set SUBDOMAIN_NAME to a different value.",
                    $plain,
                    $fallback
                );

                throw new ForgeValidationException($message, 422, [$message]);
            }

            $this->information(sprintf("---> Created the site with the fallback name '%s'.", $fallback));

            return $site;
        }
    }

    private function isNameUnavailable(ForgeValidationException $e): bool
    {
        return Str::contains(
            Str::lower(implode(' ', [$e->getMessage(), ...$e->errors()])),
            'name is unavailable'
        );
    }

    private function gatherSiteData(ForgeService $service): array
    {
        $data = [
            'type' => $service->setting->projectType,
            'domain_mode' => $service->usesOnForgeDomain() ? 'on-forge' : 'custom',
            'name' => $service->getSiteName(),
            'www_redirect_type' => 'none',
            'allow_wildcard_subdomains' => false,
            'php_version' => $service->setting->phpVersion,
            'root_directory' => $service->setting->rootDirectory,
            'web_directory' => $service->setting->directory,
            'source_control_provider' => $service->setting->gitProvider,
            'repository' => $service->setting->gitProvider !== 'custom' ? $service->setting->repository : $service->setting->repositoryUrl,
            'branch' => $service->setting->branch,
            'push_to_deploy' => $service->setting->quickDeploy,
        ];

        // Forge requires the keypair at create-time; generate_deploy_key alone is rejected.
        if ($service->setting->deployKeyPublic && $service->setting->deployKeyPrivate) {
            $data['public_deploy_key'] = $service->setting->deployKeyPublic;
            $data['private_deploy_key'] = $service->setting->deployKeyPrivate;
        }

        if ($nginxTemplate = $service->setting->nginxTemplate) {
            $this->information('---> Use the specified Nginx template.');

            $data['nginx_template_id'] = (int) $nginxTemplate;
        }

        if ($service->setting->siteIsolationRequired) {
            $this->information('---> Enabling site isolation.');

            $data['is_isolated'] = true;
            $data['isolated_user'] = $service->getSiteIsolationUsername();
        }

        return array_filter($data, static fn ($value) => $value !== null && $value !== '');
    }

    protected function addAliases(ForgeService $service): void
    {
        foreach ($service->getFormattedAliases() as $alias) {
            $this->information(sprintf('---> Adding alias domain: %s', $alias));
            $service->createDomain($alias);
        }
    }
}
