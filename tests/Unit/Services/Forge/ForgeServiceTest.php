<?php

use App\Services\Forge\Api\ForgeClient;
use App\Services\Forge\Data\ForgeDatabaseData;
use App\Services\Forge\Data\ForgeDatabaseUserData;
use App\Services\Forge\Data\ForgeDeploymentData;
use App\Services\Forge\Data\ForgeSiteData;
use App\Services\Forge\ForgeService;
use App\Services\Forge\ForgeSetting;
use Illuminate\Support\Sleep;

test('it gets the site link using the environment URL when explicitly provided', function () {

    $setting = Mockery::mock(ForgeSetting::class);
    $setting->environmentUrl = 'https://foo.bar';

    $service = new ForgeService($setting, Mockery::mock(ForgeClient::class));

    expect($service->getSiteLink())->toBe('https://foo.bar');
});

test('it gets the site link using HTTPS when SSL is required', function () {

    $setting = Mockery::mock(ForgeSetting::class);
    $setting->environmentUrl = null;
    $setting->domain = 'foo.bar';
    $setting->sslRequired = true;

    $service = new ForgeService($setting, Mockery::mock(ForgeClient::class));

    $site = new ForgeSiteData(
        id: 1,
        name: 'foo.bar',
        status: null,
        username: 'forge',
        repository: null,
        webDirectory: '/home/forge/foo.bar/public',
        rootDirectory: '/home/forge/foo.bar',
        directory: '/public',
        deploymentUrl: null,
    );
    $service->setSite($site);

    expect($service->getSiteLink())->toBe('https://foo.bar');
});

test('it gets the site link using HTTP when SSL is not required', function () {

    $setting = Mockery::mock(ForgeSetting::class);
    $setting->environmentUrl = null;
    $setting->domain = 'foo.bar';
    $setting->sslRequired = false;

    $service = new ForgeService($setting, Mockery::mock(ForgeClient::class));

    $site = new ForgeSiteData(
        id: 1,
        name: 'foo.bar',
        status: null,
        username: 'forge',
        repository: null,
        webDirectory: '/home/forge/foo.bar/public',
        rootDirectory: '/home/forge/foo.bar',
        directory: '/public',
        deploymentUrl: null,
    );
    $service->setSite($site);

    expect($service->getSiteLink())->toBe('http://foo.bar');
});

test('it gets the site aliases from settings', function () {

    $setting = Mockery::mock(ForgeSetting::class);
    $setting->subdomainName = 'test-domain';
    $setting->aliases = 'alias1.com, alias2.de, alias3.se';

    $service = new ForgeService($setting, Mockery::mock(ForgeClient::class));

    expect($service->getFormattedAliases())
        ->toBeArray()
        ->toBe([
            'test-domain.alias1.com',
            'test-domain.alias2.de',
            'test-domain.alias3.se',
        ]);
});

test('it handles empty aliases string correctly', function () {
    $setting = Mockery::mock(ForgeSetting::class);
    $setting->subdomainName = 'test-domain';
    $setting->aliases = '';

    $service = new ForgeService($setting, Mockery::mock(ForgeClient::class));

    expect($service->getFormattedAliases())
        ->toBeArray()
        ->toBe([]);
});

test('it waits for the deployment triggered after deploySite', function () {
    Sleep::fake();

    $setting = Mockery::mock(ForgeSetting::class);
    $setting->server = '1';
    $setting->timeoutSeconds = 60;

    $client = Mockery::mock(ForgeClient::class);
    $service = new ForgeService($setting, $client);
    $service->site = new ForgeSiteData(
        id: 2,
        name: 'foo.test',
        status: 'installed',
        username: 'forge',
        repository: null,
        webDirectory: null,
        rootDirectory: null,
        directory: null,
        deploymentUrl: null,
    );

    $old = new ForgeDeploymentData('10', 'finished', 'Installation');
    $deploying = new ForgeDeploymentData('11', 'deploying', 'API');
    $finished = new ForgeDeploymentData('11', 'finished', 'API');

    $client->shouldReceive('listSiteDeployments')->once()->with('1', 2)->andReturn([$old]);
    $client->shouldReceive('deploySite')->once()->with('1', 2);
    $client->shouldReceive('listSiteDeployments')->twice()->with('1', 2)->andReturn([$old, $deploying], [$old, $finished]);

    $service->deploySite(true);

    Sleep::assertSequence([
        Sleep::for(5)->seconds(),
    ]);
});

test('it fails when the triggered deployment fails', function () {
    Sleep::fake();

    $setting = Mockery::mock(ForgeSetting::class);
    $setting->server = '1';
    $setting->timeoutSeconds = 60;

    $client = Mockery::mock(ForgeClient::class);
    $service = new ForgeService($setting, $client);
    $service->site = new ForgeSiteData(
        id: 2,
        name: 'foo.test',
        status: 'installed',
        username: 'forge',
        repository: null,
        webDirectory: null,
        rootDirectory: null,
        directory: null,
        deploymentUrl: null,
    );

    $failed = new ForgeDeploymentData('11', 'failed', 'API');

    $client->shouldReceive('listSiteDeployments')->once()->andReturn([]);
    $client->shouldReceive('deploySite')->once();
    $client->shouldReceive('listSiteDeployments')->once()->andReturn([$failed]);

    expect(fn () => $service->deploySite(true))
        ->toThrow(RuntimeException::class, 'Site deployment failed with status [failed].');
});

test('it waits for the created database and user to become ready', function () {
    Sleep::fake();

    $setting = Mockery::mock(ForgeSetting::class);
    $setting->server = '1';
    $setting->timeoutSeconds = 60;

    $client = Mockery::mock(ForgeClient::class);
    $service = new ForgeService($setting, $client);

    $client->shouldReceive('createDatabase')->once()->with('1', [
        'name' => 'pr162_test',
        'user' => 'pr162_test',
        'password' => 'secret',
    ]);
    $client->shouldReceive('listDatabases')->twice()->with('1')->andReturn(
        [new ForgeDatabaseData('1', 'pr162_test', 'installing')],
        [new ForgeDatabaseData('1', 'pr162_test', 'installed')]
    );
    $client->shouldReceive('listDatabaseUsers')->twice()->with('1')->andReturn(
        [new ForgeDatabaseUserData('2', 'pr162_test', [], 'installing')],
        [new ForgeDatabaseUserData('2', 'pr162_test', [], 'installed')]
    );

    $service->createDatabase([
        'name' => 'pr162_test',
        'user' => 'pr162_test',
        'password' => 'secret',
    ]);

    Sleep::assertSequence([
        Sleep::for(2)->seconds(),
    ]);
});
