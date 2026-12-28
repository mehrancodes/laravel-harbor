<?php

use App\Services\Forge\Data\ForgeJobData;
use App\Services\Forge\Pipeline\RemoveTaskScheduler;

test('it removes a scheduler job with plain php or the versioned php', function (string $command) {
    $service = configureMockService(['server' => '1'], ['phpVersion' => 'php84', 'name' => 'a.test']);
    $service->client->shouldReceive('listJobs')->andReturn([
        new ForgeJobData(id: 9, name: 'x', command: $command, user: 'forge'),
        new ForgeJobData(id: 10, name: 'y', command: 'php8.4 /home/forge/other.test/artisan schedule:run', user: 'forge'),
    ]);
    $service->client->shouldReceive('deleteJob')->once()->with('1', 9);

    (new RemoveTaskScheduler)($service, fn ($s) => $s);
})->with([
    'php /home/forge/a.test/artisan schedule:run',
    'php8.4 /home/forge/a.test/artisan schedule:run',
]);
