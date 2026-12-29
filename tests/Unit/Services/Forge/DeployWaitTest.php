<?php

use App\Services\Forge\Data\ForgeDeploymentData;
use App\Services\Forge\Data\ForgeServerData;
use App\Services\Forge\Pipeline\DeploySite;
use App\Services\Forge\Pipeline\SeedDatabase;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    $this->service = configureMockService(['server' => '1', 'organization' => 'acme', 'timeoutSeconds' => 60], ['status' => 'installed']);
});

test('without waitOnDeploy the deployment is not followed', function () {
    $this->service->client->shouldReceive('deploySite')->once();
    $this->service->client->shouldNotReceive('listDeployments');
    $this->service->client->shouldNotReceive('getSite');

    $this->service->deploySite(false);

    expect($this->service->deploymentFinished)->toBeNull();
});

test('waitOnDeploy no longer returns on the installed site status', function () {
    $this->service->client->shouldReceive('deploySite')->once();
    $old = new ForgeDeploymentData(10, 'finished');
    $this->service->client->shouldReceive('listDeployments')->andReturn([$old], [$old, new ForgeDeploymentData(11, 'failed')]);
    $this->service->client->shouldNotReceive('getSite');

    $this->service->deploySite(true);

    expect($this->service->deploymentFinished)->toBeFalse()
        ->and($this->service->deploymentId)->toBe(11);
});

test('a deployment that never ends times out as failed', function () {
    $this->service->setting->timeoutSeconds = 0;
    $this->service->client->shouldReceive('deploySite')->once();
    $this->service->client->shouldReceive('listDeployments')->andReturn([new ForgeDeploymentData(11, 'deploying')]);

    $this->service->deploySite(true);

    expect($this->service->deploymentFinished)->toBeFalse();
});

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

    $this->service->deploySite(true);

    expect($this->service->deploymentFinished)->toBeTrue();
    Sleep::assertSleptTimes(2);
});

test('when followed a failed deployment is recorded instead of thrown', function (string $status) {
    $this->service->client->shouldReceive('deploySite')->once();
    $this->service->client->shouldReceive('listDeployments')->andReturn([], [new ForgeDeploymentData(11, $status)]);

    $this->service->deploySite(true);

    expect($this->service->deploymentFinished)->toBeFalse();
})->with(['failed', 'failed-build', 'cancelled']);

test('the deploy pipe follows the deployment with waitOnDeploy, or for a seed on a new site', function (bool $wait, bool $newSite, bool|string $seed, bool $follows) {
    $this->service->siteNewlyMade = $newSite;
    $this->service->setting->dbSeed = $seed;
    $this->service->setting->waitOnDeploy = $wait;
    $this->service->shouldReceive('deploySite')->once()->with($follows);

    (new DeploySite)($this->service, fn () => 'next');
})->with([
    'wait, no seed' => [true, true, false, true],
    'wait on an existing site' => [true, false, false, true],
    'no wait, no seed' => [false, true, false, false],
    'seed on an existing site, no wait' => [false, false, true, false],
    'seed on a new site, no wait' => [false, true, true, true],
]);

test('a failed deployment shows its output, and a log link when the output cannot be fetched', function (bool $fetchable) {
    $this->service->deploymentFinished = false;
    $this->service->deploymentId = 11;
    $this->service->setting->waitOnDeploy = true;
    $this->service->shouldReceive('deploySite')->once();
    $expectation = $this->service->client->shouldReceive('getDeploymentOutput')->with('1', 1, 11);
    $fetchable ? $expectation->andReturn('composer exploded') : $expectation->andThrow(new RuntimeException('boom'));

    expect($this->service->failedDeploymentOutput())->toBe($fetchable ? 'composer exploded' : null)
        ->and($this->service->deploymentLogLink())->toContain('https://forge.laravel.com/');

    (new DeploySite)($this->service, fn () => 'next');
})->with([true, false]);

test('the pull request comment carries a note for a failed deployment only', function (bool $failed) {
    $this->service->siteNewlyMade = true;
    $this->service->deploymentFinished = $failed ? false : true;
    $this->service->setting->dbCreationRequired = false;
    $this->service->shouldReceive('getSiteLink')->andReturn('https://x.test');
    $this->service->securityLogin = null;

    $this->service->setting->gitCommentEnabled = true;
    $this->service->setting->gitIssueNumber = 5;
    $captured = null;
    $git = Mockery::mock(\App\Services\Git\Contracts\GitProvider::class);
    $git->shouldReceive('comment')->once()->andReturnUsing(function ($n, $body) use (&$captured) {
        $captured = $body;
    });
    (new \App\Services\Forge\Pipeline\PutCommentOnPullRequest($git, new \App\Services\Comments\CommentService))($this->service, fn () => 'next');

    expect(str_contains($captured, 'Deployment failed'))->toBe($failed);
})->with([true, false]);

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

test('a failed deployment still lets the next step run, with or without fetchable output', function (bool $fetchable) {
    $this->service->deploymentFinished = false;
    $this->service->deploymentId = 11;
    $this->service->setting->waitOnDeploy = true;
    $this->service->shouldReceive('deploySite')->once();
    $expectation = $this->service->client->shouldReceive('getDeploymentOutput')->with('1', 1, 11);
    $fetchable ? $expectation->andReturn('composer exploded') : $expectation->andThrow(new RuntimeException('boom'));

    expect((new DeploySite)($this->service, fn () => 'next'))->toBe('next');
})->with([true, false]);

test('a failed seed command stays a warning and the run goes on', function () {
    $this->service->siteNewlyMade = true;
    $this->service->setting->dbSeed = true;
    $this->service->deploymentFinished = true;
    $this->service->client->shouldReceive('runSiteCommandAndFind')->once()->andReturn(
        new \App\Services\Forge\Data\ForgeSiteCommandData(1, 1, 1, 'php artisan db:seed --force', 'failed', 'seed boom', 1)
    );
    $this->service->shouldReceive('waitForSiteCommand')->andReturnArg(0);

    expect((new SeedDatabase)($this->service, fn () => 'next'))->toBe('next');
});

test('the log link uses the organization, the server slug and the site id', function () {
    $this->service->setting->organization = 'acme';
    $this->service->server = new ForgeServerData(1, 'mellow-hill', null, slug: 'mellow-hill-x2f');

    expect($this->service->deploymentLogLink())
        ->toBe('https://forge.laravel.com/acme/mellow-hill-x2f/'.$this->service->site->id);
});

test('the log link falls back to the server name when Forge sends no slug', function () {
    $this->service->setting->organization = 'acme';
    $this->service->server = new ForgeServerData(1, 'Mellow Hill', null);

    expect($this->service->deploymentLogLink())
        ->toBe('https://forge.laravel.com/acme/mellow-hill/'.$this->service->site->id);
});
