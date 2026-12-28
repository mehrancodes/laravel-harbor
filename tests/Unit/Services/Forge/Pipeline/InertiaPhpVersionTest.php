<?php

use App\Services\Forge\Data\ForgeDaemonData;
use App\Services\Forge\Pipeline\EnableInertiaSupport;
use App\Services\Forge\Pipeline\RemoveInertiaSupport;

test('it starts and stops inertia with the site php version', function () {
    $service = configureMockService(
        ['inertiaSsrEnabled' => true, 'server' => '1'],
        ['phpVersion' => 'php84', 'rootDirectory' => '/home/forge/a.test']
    );
    $service->siteNewlyMade = true;

    $service->client->shouldReceive('createDaemon')->once()->with('1', Mockery::on(
        fn ($p) => $p['command'] === 'php8.4 artisan inertia:start-ssr'
    ));
    $service->client->shouldReceive('getSiteDeploymentScript')->once()->andReturn('cd x');
    $service->client->shouldReceive('updateSiteDeploymentScript')->once()
        ->with('1', 1, "cd x\n\nphp8.4 artisan inertia:stop-ssr", null);

    (new EnableInertiaSupport)($service, fn ($s) => $s);
});

test('it removes an inertia daemon started with plain php or the versioned php', function (string $command) {
    $service = configureMockService(
        ['inertiaSsrEnabled' => true, 'server' => '1'],
        ['phpVersion' => 'php84', 'rootDirectory' => '/home/forge/a.test']
    );
    $service->client->shouldReceive('listDaemons')->andReturn([
        new ForgeDaemonData(id: 5, command: $command, user: 'forge', directory: '/home/forge/a.test'),
    ]);
    $service->client->shouldReceive('deleteDaemon')->once()->with('1', 5);

    (new RemoveInertiaSupport)($service, fn ($s) => $s);
})->with(['php artisan inertia:start-ssr', 'php8.4 artisan inertia:start-ssr']);
