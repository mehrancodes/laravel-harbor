<?php

use App\Services\Forge\Api\ForgeClient;
use App\Services\Forge\Api\ForgeConnector;
use App\Services\Forge\Api\SaloonForgeClient;
use App\Services\Forge\Api\Support\CursorPaginator;
use App\Services\Forge\ForgeService;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * @param  array<int, string>  $siteNames  names of the sites the fake server lists
 */
function teardownLookup(array $siteNames, array $overrides = []): ArrayObject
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
    $record = fn (string $label, MockResponse $response) => function (PendingRequest $request) use ($label, $response, $calls) {
        $calls[] = $label.' '.$request->getMethod()->value;

        return $response;
    };

    $sites = array_map(fn ($name, $i) => ['id' => (string) ($i + 1), 'type' => 'sites', 'attributes' => ['name' => $name, 'status' => 'installed', 'user' => 'forge']], $siteNames, array_keys($siteNames));

    $mock = new MockClient([
        '*/servers/111111/sites/1/deployments*' => MockResponse::make(['data' => []]),
        '*/servers/111111/sites/1' => $record('site', MockResponse::make([], 204)),
        '*/servers/111111/sites*' => MockResponse::make(['data' => $sites]),
        '*/servers/111111' => MockResponse::make(['data' => ['id' => '111111', 'type' => 'servers', 'attributes' => ['name' => 'mellow-hill', 'slug' => 'mellow-hill-x2f']]]),
        '*' => $record('other', MockResponse::make(['data' => []])),
    ]);

    $connector = new ForgeConnector('token');
    $connector->withMockClient($mock);
    app()->instance(ForgeClient::class, new SaloonForgeClient($connector, new CursorPaginator, 'my-org'));

    return $calls;
}

test('teardown exits 0 when the site is found', function () {
    $calls = teardownLookup(['preview.harbor.test']);

    $this->artisan('teardown')
        ->expectsOutputToContain('Environment teardown successful!')
        ->assertExitCode(0);

    expect($calls->getArrayCopy())->toContain('site DELETE');
});

test('teardown exits 1, names the host and removes nothing when no site is found', function () {
    $calls = teardownLookup(['other.harbor.test']);

    $this->artisan('teardown')
        ->expectsOutputToContain('Site not found: preview.harbor.test. Nothing was removed.')
        ->doesntExpectOutputToContain('Environment teardown successful!')
        ->assertExitCode(1);

    expect($calls->getArrayCopy())->toBe([]);
});

test('teardown shows the full suffixed on-forge.com host when no site is found', function () {
    $calls = teardownLookup([], ['domain' => 'on-forge.com']);
    $host = app(ForgeService::class)->getSuffixedSubdomain().'.on-forge.com';

    expect($host)->not->toBe('preview.on-forge.com');

    $this->artisan('teardown')
        ->expectsOutputToContain("Site not found: {$host}. Nothing was removed.")
        ->assertExitCode(1);

    expect($calls->getArrayCopy())->toBe([]);
});
