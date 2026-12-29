<?php

use App\Services\Forge\Api\ForgeClient;
use App\Services\Forge\Api\ForgeConnector;
use App\Services\Forge\Api\SaloonForgeClient;
use App\Services\Forge\Api\Support\CursorPaginator;
use Illuminate\Support\Sleep;
use Saloon\Enums\Method;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;

function provisionWithDeployments(array $deploymentsAfterTrigger, ?MockResponse $log = null): MockClient
{
    Sleep::fake();
    configureForgeProvisioning(['wait_on_deploy' => true]);

    $responses = [
        MockResponse::make(['data' => ['id' => '111111', 'type' => 'servers', 'attributes' => ['name' => 'mellow-hill', 'slug' => 'mellow-hill-x2f']]]),
        MockResponse::make(['data' => []]),
        MockResponse::make(['data' => [
            'id' => '1',
            'type' => 'sites',
            'attributes' => ['name' => 'preview.harbor.test', 'status' => 'installed', 'repository' => 'acme/example'],
        ]], 201),
        MockResponse::make(['data' => [['id' => '10', 'type' => 'deployments', 'attributes' => ['status' => 'finished']]]]),
        MockResponse::make([], 202),
        MockResponse::make(['data' => [
            ['id' => '10', 'type' => 'deployments', 'attributes' => ['status' => 'finished']],
            ...$deploymentsAfterTrigger,
        ]]),
    ];

    if ($log) {
        $responses[] = $log;
    }

    $mock = new MockClient($responses);
    $connector = new ForgeConnector('token');
    $connector->withMockClient($mock);
    app()->instance(ForgeClient::class, new SaloonForgeClient($connector, new CursorPaginator, 'my-org'));

    return $mock;
}

function deployment(int $id, string $status): array
{
    return ['id' => (string) $id, 'type' => 'deployments', 'attributes' => ['status' => $status]];
}

test('provision exits 1 and shows the deployment output when the deployment fails', function () {
    $mock = provisionWithDeployments([deployment(11, 'failed')], MockResponse::make([
        'data' => ['id' => '11', 'type' => 'deployment-logs', 'attributes' => ['output' => 'composer exploded']],
    ]));

    $this->artisan('provision')
        ->expectsOutputToContain('composer exploded')
        ->doesntExpectOutputToContain('Provisioning complete!')
        ->assertExitCode(1);

    $mock->assertSent(fn (Request $request) => $request->getMethod() === Method::GET
        && str_ends_with($request->resolveEndpoint(), '/sites/1/deployments/11/log'));
});

test('provision exits 1 and gives a link when the deployment output cannot be fetched', function () {
    provisionWithDeployments([deployment(11, 'failed')], MockResponse::make(['message' => 'boom'], 500));

    $this->artisan('provision')
        ->expectsOutputToContain('/mellow-hill-x2f/1')
        ->doesntExpectOutputToContain('Provisioning complete!')
        ->assertExitCode(1);
});

test('provision still completes with exit 0 when the deployment finishes', function () {
    $mock = provisionWithDeployments([deployment(11, 'finished')], MockResponse::make([
        'data' => ['id' => '1', 'type' => 'sites', 'attributes' => ['name' => 'preview.harbor.test', 'status' => 'installed', 'repository' => 'acme/example']],
    ]));

    $this->artisan('provision')->expectsOutputToContain('Provisioning complete!')->assertExitCode(0);

    $mock->assertNotSent(fn (Request $request) => str_ends_with($request->resolveEndpoint(), '/log'));
});
