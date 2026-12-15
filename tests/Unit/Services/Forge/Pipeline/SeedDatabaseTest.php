<?php

use App\Services\Forge\Data\ForgeSiteCommandData;
use App\Services\Forge\Exceptions\ProvisioningException;
use App\Services\Forge\Pipeline\SeedDatabase;

test('it attempts seed when siteNewlyMade is true', function () {
    $service = configureMockService([
        'dbSeed' => true,
    ]);
    $service->siteNewlyMade = true;

    $next = fn () => true;
    $pipe = Mockery::mock(SeedDatabase::class)
        ->makePartial();
    $pipe->shouldReceive('attemptSeed')
        ->once()
        ->andReturn($next());

    expect($pipe($service, $next))->toBe(true);
});

test('it skips seed when siteNewlyMade is false', function () {
    $service = configureMockService([
        'dbSeed' => true,
    ]);
    $service->siteNewlyMade = false;

    $next = fn () => true;
    $pipe = Mockery::mock(SeedDatabase::class)
        ->makePartial();
    $pipe->shouldReceive('attemptSeed')
        ->never();

    expect($pipe($service, $next))->toBe(true);
});

test('it generates seed command without phpVersion', function () {
    $service = configureMockService([
        'dbSeed' => true,
    ]);
    $service->siteNewlyMade = true;

    $pipe = new SeedDatabase;

    expect($pipe->buildSeedCommandContent($service))
        ->toBe('php artisan db:seed --force --no-interaction');
});

test('it generates seed command with phpVersion', function () {
    $service = configureMockService(
        settings: [
            'dbSeed' => true,
        ],
        siteAttributes: [
            'phpVersion' => 'php81',
        ]
    );
    $service->siteNewlyMade = true;

    $pipe = new SeedDatabase;

    expect($pipe->buildSeedCommandContent($service))
        ->toBe('php8.1 artisan db:seed --force --no-interaction');
});

test('it generates seed command with live Forge PHP version format', function (string $phpVersion, string $expected) {
    $service = configureMockService(
        settings: [
            'dbSeed' => true,
        ],
        siteAttributes: [
            'phpVersion' => $phpVersion,
        ]
    );
    $service->siteNewlyMade = true;

    $pipe = new SeedDatabase;

    expect($pipe->buildSeedCommandContent($service))
        ->toBe($expected);
})->with([
    'PHP 8.5' => ['PHP 8.5', 'php8.5 artisan db:seed --force --no-interaction'],
    'php85' => ['php85', 'php8.5 artisan db:seed --force --no-interaction'],
    'php8.2' => ['php8.2', 'php8.2 artisan db:seed --force --no-interaction'],
    '8.1' => ['8.1', 'php8.1 artisan db:seed --force --no-interaction'],
]);

test('it generates seed command with custom seeder', function () {
    $service = configureMockService([
        'dbSeed' => 'FooSeeder',
    ]);
    $service->siteNewlyMade = true;

    $pipe = new SeedDatabase;

    expect($pipe->buildSeedCommandContent($service))
        ->toBe("php artisan db:seed --force --no-interaction --class='FooSeeder'");
});

test('it preserves backslashes in a fully qualified seeder class name', function () {
    $service = configureMockService([
        'dbSeed' => 'Database\\Seeders\\DatabaseSeeder',
    ]);
    $service->siteNewlyMade = true;

    $pipe = new SeedDatabase;

    expect($pipe->buildSeedCommandContent($service))
        ->toBe("php artisan db:seed --force --no-interaction --class='Database\\Seeders\\DatabaseSeeder'");
});

test('it treats truthy env strings as a boolean flag', function (mixed $value) {
    $service = configureMockService([
        'dbSeed' => $value,
    ]);
    $service->siteNewlyMade = true;

    $pipe = new SeedDatabase;

    expect($pipe->buildSeedCommandContent($service))
        ->toBe('php artisan db:seed --force --no-interaction');
})->with([true, '1', 'true', 'yes', 'on']);

test('it skips falsey env strings', function (mixed $value) {
    $service = configureMockService([
        'dbSeed' => $value,
    ]);
    $service->siteNewlyMade = true;

    $next = fn () => true;
    $pipe = Mockery::mock(SeedDatabase::class)->makePartial();
    $pipe->shouldReceive('attemptSeed')->never();

    expect($pipe($service, $next))->toBe(true);
})->with([false, '', '0', 'false', 'no', 'off']);

test('it executes seed command with finished response', function () {
    $service = configureMockService(
        settings: [
            'dbSeed' => true,
            'server' => 1,
        ],
        siteAttributes: [
            'id' => 2,
        ]
    );
    $service->siteNewlyMade = true;

    $siteCommand = new ForgeSiteCommandData(
        id: 10,
        serverId: 1,
        siteId: 2,
        command: 'php artisan db:seed --force --no-interaction',
        status: 'finished',
        output: '',
        exitCode: 0,
    );

    $service->client->shouldReceive('runSiteCommand')
        ->with(1, 2, 'php artisan db:seed --force --no-interaction')
        ->once()
        ->andReturn($siteCommand);

    $service->shouldReceive('waitForSiteCommand')
        ->with($siteCommand)
        ->once()
        ->andReturn($siteCommand);

    $next = fn () => true;

    $pipe = new SeedDatabase;
    $result = $pipe->attemptSeed($service, $next);

    expect($result)->toBe(true);
});

test('it fails seed command with failure status', function () {
    $service = configureMockService([
        'dbSeed' => true,
        'server' => 1,
    ]);

    $siteCommand = new ForgeSiteCommandData(
        id: 10,
        serverId: 1,
        siteId: 1,
        command: 'php artisan db:seed --force --no-interaction',
        status: 'failed',
        output: 'oops',
        exitCode: 1,
    );

    $service->client->shouldReceive('runSiteCommand')->once()->andReturn($siteCommand);
    $service->shouldReceive('waitForSiteCommand')->with($siteCommand)->once()->andReturn($siteCommand);

    $pipe = new SeedDatabase;

    expect(fn () => $pipe->attemptSeed($service, fn () => true))
        ->toThrow(ProvisioningException::class, '---> Database seed failed with message: oops');
});

test('it fails seed when command finishes with a non-zero exit code', function () {
    $service = configureMockService([
        'dbSeed' => true,
        'server' => 1,
    ]);

    $siteCommand = new ForgeSiteCommandData(
        id: 10,
        serverId: 1,
        siteId: 1,
        command: 'php artisan db:seed --force --no-interaction',
        status: 'finished',
        output: 'bad',
        exitCode: 2,
    );

    $service->client->shouldReceive('runSiteCommand')->once()->andReturn($siteCommand);
    $service->shouldReceive('waitForSiteCommand')->with($siteCommand)->once()->andReturn($siteCommand);

    $pipe = new SeedDatabase;

    expect(fn () => $pipe->attemptSeed($service, fn () => true))
        ->toThrow(ProvisioningException::class, '---> Database seed failed with message: bad');
});

test('it fails seed when command does not finish', function () {
    $service = configureMockService([
        'dbSeed' => true,
        'server' => 1,
    ]);

    $siteCommand = new ForgeSiteCommandData(
        id: 10,
        serverId: 1,
        siteId: 1,
        command: 'php artisan db:seed --force --no-interaction',
        status: null,
        output: null,
        exitCode: null,
    );

    $service->client->shouldReceive('runSiteCommand')->once()->andReturn($siteCommand);
    $service->shouldReceive('waitForSiteCommand')->with($siteCommand)->once()->andReturn($siteCommand);

    $pipe = new SeedDatabase;

    expect(fn () => $pipe->attemptSeed($service, fn () => true))
        ->toThrow(ProvisioningException::class, '---> Database seed did not finish (status: unknown).');
});
