<?php

use App\Services\Forge\Api\ForgeClient;
use App\Services\Forge\Api\ForgeConnector;
use App\Services\Forge\Api\SaloonForgeClient;
use App\Services\Forge\Api\Support\CursorPaginator;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * @param  array<int, string|null>  $deploymentStatuses  what each deployment poll sees; the last one repeats. null = no deployment
 * @return array{0: MockClient, 1: ArrayObject}
 */
function teardownWithDeployments(array $deploymentStatuses, array $overrides = []): array
{
    Sleep::fake();
    config()->set('forge', array_replace(config('forge'), [
        'token' => 'token',
        'organization' => 'my-org',
        'server' => '111111',
        'domain' => 'harbor.test',
        'repository' => 'acme/example',
        'branch' => 'main',
        'subdomain_name' => 'preview',
        'job_scheduler_required' => false,
        'inertia_ssr_enabled' => false,
        'timeout_seconds' => 180,
    ], $overrides));

    $calls = new ArrayObject;
    $polls = 0;

    $record = function (string $label, MockResponse $response) use ($calls) {
        return function (PendingRequest $request) use ($label, $response, $calls) {
            $calls[] = $label.' '.$request->getMethod()->value;

            return $response;
        };
    };

    $mock = new MockClient([
        '*/servers/111111/sites/1/deployments*' => function (PendingRequest $request) use ($calls, &$polls, $deploymentStatuses) {
            $status = $deploymentStatuses[min($polls++, count($deploymentStatuses) - 1)];
            $calls[] = 'deployments '.$request->getMethod()->value;

            return MockResponse::make(['data' => $status === null ? [] : [
                ['id' => '10', 'type' => 'deployments', 'attributes' => ['status' => $status]],
            ]]);
        },
        '*/servers/111111/sites/1' => $record('site', MockResponse::make([], 204)),
        '*/servers/111111/sites*' => MockResponse::make(['data' => [
            ['id' => '1', 'type' => 'sites', 'attributes' => ['name' => 'preview.harbor.test', 'status' => 'installed', 'user' => 'forge']],
        ]]),
        '*/servers/111111/jobs*' => $record('jobs', MockResponse::make(['data' => []])),
        '*/servers/111111/daemons*' => $record('daemons', MockResponse::make(['data' => []])),
        '*/servers/111111/databases*' => $record('databases', MockResponse::make(['data' => []])),
        '*/servers/111111/database-users*' => $record('database-users', MockResponse::make(['data' => []])),
        '*/servers/111111' => MockResponse::make(['data' => ['id' => '111111', 'type' => 'servers', 'attributes' => ['name' => 'mellow-hill', 'slug' => 'mellow-hill-x2f']]]),
        '*' => MockResponse::make(['data' => []]),
    ]);

    $connector = new ForgeConnector('token');
    $connector->withMockClient($mock);
    app()->instance(ForgeClient::class, new SaloonForgeClient($connector, new CursorPaginator, 'my-org'));

    return [$mock, $calls];
}

test('teardown waits for a running deployment before removing anything and deleting the site', function () {
    [, $log] = teardownWithDeployments(['running', 'running', 'finished']);

    $this->artisan('teardown')->assertExitCode(0);

    $calls = $log->getArrayCopy();
    $deployments = array_keys(array_filter($calls, fn ($c) => $c === 'deployments GET'));
    $firstRemoval = array_key_first(array_filter($calls, fn ($c) => $c !== 'deployments GET'));
    $deleteAt = array_search('site DELETE', $calls, true);

    // Three polls until it has ended, and one more right before the delete.
    expect(count($deployments))->toBe(4)
        ->and($firstRemoval)->toBeGreaterThan($deployments[2])
        ->and($deployments[3])->toBe($deleteAt - 1)
        ->and($deleteAt)->toBe(array_key_last($calls));
});

test('teardown waits again for a deployment that started while it was removing things', function () {
    [, $log] = teardownWithDeployments(['finished', 'running', 'finished']);

    $this->artisan('teardown')->assertExitCode(0);

    $calls = $log->getArrayCopy();
    $deleteAt = array_search('site DELETE', $calls, true);

    expect(array_slice($calls, $deleteAt - 2, 2))->toBe(['deployments GET', 'deployments GET'])
        ->and($deleteAt)->toBe(array_key_last($calls));
});

test('teardown warns and still finishes when a deployment never ends', function () {
    [, $log] = teardownWithDeployments(['running'], ['timeout_seconds' => 0]);

    $this->artisan('teardown')
        ->expectsOutputToContain('may be left on the server')
        ->expectsOutputToContain('Environment teardown successful!')
        ->assertExitCode(0);

    expect($log->getArrayCopy())->toContain('site DELETE');
});

test('teardown does not wait when there is no deployment or it has ended', function (?string $status) {
    [, $log] = teardownWithDeployments([$status]);

    $this->artisan('teardown')->doesntExpectOutputToContain('may be left on the server')->assertExitCode(0);
    $calls = $log->getArrayCopy();

    expect(array_keys(array_filter($calls, fn ($c) => $c === 'deployments GET')))->toHaveCount(2)
        ->and($calls)->toContain('site DELETE');
})->with([[null], ['finished'], ['failed']]);
