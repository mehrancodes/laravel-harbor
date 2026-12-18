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

use App\Services\Forge\ForgeService;
use App\Traits\Outputifier;
use Closure;

class DeploySite
{
    use Outputifier;

    public function __invoke(ForgeService $service, Closure $next)
    {
        $this->information('Start deploying the site.');

        // Only a seed on a new site needs the deployment to have finished (composer install, migrations).
        $followDeployment = $service->siteNewlyMade && (bool) $service->setting->dbSeed;

        $service->deploySite($service->setting->waitOnDeploy, $followDeployment);

        return $next($service);
    }
}
