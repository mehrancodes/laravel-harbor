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

class WaitForRunningDeployment
{
    use Outputifier;

    public function __invoke(ForgeService $service, Closure $next)
    {
        $this->information('Waiting for any running deployment to end.');

        if (! $service->waitForRunningDeploymentToEnd()) {
            $this->warning('A deployment was still running when the timeout ran out. The site folder may be left on the server.');
        }

        return $next($service);
    }
}
