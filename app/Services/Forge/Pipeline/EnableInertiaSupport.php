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

class EnableInertiaSupport
{
    use Outputifier;

    public function __invoke(ForgeService $service, Closure $next)
    {
        if (! $service->setting->inertiaSsrEnabled) {
            return $next($service);
        }

        if (! $service->siteNewlyMade) {
            return $next($service);
        }

        $this->addDaemonToStartInertiaSsr($service);

        $this->addCommandToStopInertiaOnReDeploy($service);

        return $next($service);
    }

    protected function php(ForgeService $service): string
    {
        return PhpExecutable::run($service->site->phpVersion ?? $service->setting->phpVersion);
    }

    protected function addDaemonToStartInertiaSsr(ForgeService $service): void
    {
        $this->information('Create a daemon for Inertia.js SSR.');

        $service->createDaemon([
            'command' => $this->php($service).' artisan inertia:start-ssr',
            'user' => $service->site->username,
            'directory' => $service->siteDirectory(),
            'name' => 'Inertia SSR',
            'processes' => 1,
        ]);
    }

    protected function addCommandToStopInertiaOnReDeploy(ForgeService $service): void
    {
        $script = $service->siteDeploymentScript();

        if (! str_contains($script, $command = $this->php($service).' artisan inertia:stop-ssr')) {
            $this->information('Including stop command for Inertia SSR in deploy script.');

            $service->updateSiteDeploymentScript($script."\n\n$command");
        }
    }
}
