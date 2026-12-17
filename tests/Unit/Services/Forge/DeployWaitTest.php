<?php

use App\Services\Forge\Data\ForgeDeploymentData;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    $this->service = configureMockService(['server' => '1', 'timeoutSeconds' => 60], ['status' => 'installed']);
    $this->service->client->shouldReceive('deploySite')->once();
});

test('it follows the new deployment until it finishes, not the earlier one', function () {
    $old = new ForgeDeploymentData(10, 'finished');

    $this->service->client->shouldReceive('listDeployments')->times(4)->andReturn(
        [$old],
        [$old],
        [$old, new ForgeDeploymentData(11, 'deploying')],
        [$old, new ForgeDeploymentData(11, 'finished')],
    );
    $this->service->client->shouldReceive('getSite')->once()->andReturn($this->service->site);

    $this->service->deploySite(true);

    Sleep::assertSleptTimes(2);
});

test('it fails when the new deployment fails', function (string $status) {
    $this->service->client->shouldReceive('listDeployments')->andReturn([], [new ForgeDeploymentData(11, $status)]);

    $this->service->deploySite(true);
})->with(['failed', 'failed-build', 'cancelled'])->throws(RuntimeException::class, 'Site deployment failed');

test('it does not look at deployments when waiting is off', function () {
    $this->service->client->shouldNotReceive('listDeployments');

    $this->service->deploySite(false);
});
