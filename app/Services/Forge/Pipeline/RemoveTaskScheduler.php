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

class RemoveTaskScheduler
{
    use Outputifier;

    public function __invoke(ForgeService $service, Closure $next)
    {
        $php = PhpExecutable::run($service->site->phpVersion ?? $service->setting->phpVersion);
        // Plain php is what older Harbor versions used.
        $commands = array_map(
            fn (string $binary) => sprintf('%s /home/%s/%s/artisan schedule:run', $binary, $service->site->username, $service->site->name),
            ['php', $php]
        );

        foreach ($service->jobs() as $job) {
            if (in_array($job->command, $commands, true)) {
                $this->information('Removing scheduled command.');

                $service->deleteJob($job->id);
            }
        }

        // Wait a few seconds to make sure the scheduler is fully removed before kicking off the next task
        sleep(10);

        return $next($service);
    }
}
