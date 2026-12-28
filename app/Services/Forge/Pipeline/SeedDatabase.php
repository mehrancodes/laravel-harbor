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

use App\Actions\PhpExecutable;
use App\Services\Forge\ForgeService;
use App\Traits\Outputifier;
use Closure;

class SeedDatabase
{
    use Outputifier;

    public function __invoke(ForgeService $service, Closure $next)
    {
        if (! ($service->setting->dbSeed)) {
            return $next($service);
        }

        if (! $service->siteNewlyMade) {
            return $next($service);
        }

        if ($service->deploymentFinished === false) {
            $this->warning('---> Database seed skipped: the deployment failed or did not finish in time. Continuing the deploy.');

            return $next($service);
        }

        return $this->attemptSeed($service, $next);
    }

    public function attemptSeed(ForgeService $service, Closure $next)
    {
        $this->information('Seeding database.');

        $content = $this->buildImportCommandContent($service);

        $siteCommand = $service->waitForSiteCommand(
            $service->client->runSiteCommandAndFind(
                $service->setting->server,
                $service->site->id,
                $content
            )
        );

        if ($siteCommand->status === 'failed') {
            $this->warning(sprintf('---> Database seed failed with message: %s. Continuing the deploy.', $siteCommand->output));

            return $next($service);
        }

        if ($siteCommand->status !== 'finished') {
            $this->warning('---> Database seed did not finish in time. Continuing the deploy.');

            return $next($service);
        }

        return $next($service);
    }

    public function buildImportCommandContent(ForgeService $service): string
    {
        $seeder = '';
        if (is_string($service->setting->dbSeed)) {
            // Quoted so the shell keeps the backslashes of a namespaced class such as Database\Seeders\DemoSeeder.
            $seeder = '--class='.escapeshellarg($service->setting->dbSeed);
        }

        return trim(sprintf(
            '%s artisan db:seed --force %s',
            PhpExecutable::run($service->site->phpVersion ?? $service->setting->phpVersion),
            $seeder
        ));
    }
}
