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

        // A seed on a new site needs the deployment to have finished (composer install, migrations), even without waitOnDeploy.
        $follow = (bool) $service->setting->waitOnDeploy || ($service->siteNewlyMade && (bool) $service->setting->dbSeed);

        $service->deploySite($follow);

        if ($service->deploymentFinished === false) {
            $this->failCommand('The deployment failed or did not finish in time.');

            $output = $service->failedDeploymentOutput();

            $this->warning($output !== null && trim($output) !== ''
                ? "Deployment output:\n".$output
                : 'Deployment output unavailable. See the deployment log: '.$service->deploymentLogLink());
        }

        return $next($service);
    }
}
