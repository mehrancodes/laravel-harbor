<?php

use App\Services\Forge\Data\ForgeDeploymentData;
use App\Services\Forge\Pipeline\DeploySite;
use App\Services\Forge\Pipeline\SeedDatabase;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    $this->service = configureMockService(['server' => '1', 'timeoutSeconds' => 60], ['status' => 'installed']);
});

test('without a seed it waits on the site status as before and never lists deployments', function () {
    $this->service->client->shouldReceive('deploySite')->once();
    $this->service->client->shouldNotReceive('listDeployments');
    $this->service->client->shouldReceive('getSite')->once()->andReturn($this->service->site);

    $this->service->deploySite(true);

    expect($this->service->deploymentFinished)->toBeNull();
});

test('without a seed a failed site status still throws as before', function () {
    $this->service->client->shouldReceive('deploySite')->once();
    $failed = clone $this->service->site;
    $failed->status = 'failed';
    $this->service->client->shouldReceive('getSite')->andReturn($failed);

    $this->service->deploySite(true);
})->throws(RuntimeException::class, 'Site deployment failed');

test('when followed it waits for the new deployment, not the earlier one', function () {
    $this->service->client->shouldReceive('deploySite')->once();
    $old = new ForgeDeploymentData(10, 'finished');
    $this->service->client->shouldReceive('listDeployments')->times(4)->andReturn(
        [$old],
        [$old],
        [$old, new ForgeDeploymentData(11, 'deploying')],
        [$old, new ForgeDeploymentData(11, 'finished')],
    );
    $this->service->client->shouldReceive('getSite')->once()->andReturn($this->service->site);

    $this->service->deploySite(true, true);

    expect($this->service->deploymentFinished)->toBeTrue();
    Sleep::assertSleptTimes(2);
});

test('when followed a failed deployment is recorded instead of thrown', function (string $status) {
    $this->service->client->shouldReceive('deploySite')->once();
    $this->service->client->shouldReceive('listDeployments')->andReturn([], [new ForgeDeploymentData(11, $status)]);

    $this->service->deploySite(false, true);

    expect($this->service->deploymentFinished)->toBeFalse();
})->with(['failed', 'failed-build', 'cancelled']);

test('the deploy pipe follows the deployment only for a seed on a new site', function (bool $newSite, bool|string $seed, bool $follows) {
    $this->service->siteNewlyMade = $newSite;
    $this->service->setting->dbSeed = $seed;
    $this->service->setting->waitOnDeploy = true;
    $this->service->shouldReceive('deploySite')->once()->with(true, $follows);

    (new DeploySite)($this->service, fn () => 'next');
})->with([
    'existing users, no seed' => [true, false, false],
    'seed on an existing site' => [false, true, false],
    'seed on a new site' => [true, true, true],
    'seeder class on a new site' => [true, 'PreviewSeeder', true],
]);

test('the seed is skipped with a warning when the followed deployment did not finish', function () {
    $this->service->siteNewlyMade = true;
    $this->service->setting->dbSeed = true;
    $this->service->deploymentFinished = false;
    $this->service->client->shouldNotReceive('runSiteCommandAndFind');

    expect((new SeedDatabase)($this->service, fn () => 'next'))->toBe('next');
});

test('optional site commands are sent without looking them up, as before', function () {
    $this->service->client->shouldReceive('runSiteCommand')->once()->with('1', 1, 'php artisan about');
    $this->service->client->shouldNotReceive('runSiteCommandAndFind');

    $this->service->executeSiteCommand('php artisan about');
});
