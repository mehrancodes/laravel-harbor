<?php

use App\Services\Forge\Api\Exceptions\ForgeValidationException as ValidationException;
use App\Services\Forge\Api\ForgeClient;
use App\Services\Forge\Api\ForgeConnector;
use App\Services\Forge\Api\SaloonForgeClient;
use App\Services\Forge\Api\Support\CursorPaginator;
use App\Services\Forge\Data\ForgeSiteData;
use App\Services\Forge\ForgeService;
use App\Services\Forge\ForgeSetting;
use App\Services\Forge\Pipeline\OrCreateNewSite;
use Illuminate\Contracts\Console\Kernel;
use Saloon\Enums\Method;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Symfony\Component\Console\Output\BufferedOutput;

use function Termwind\renderUsing;

test('it fails on incorrect payload', function ($site, $expectedErrors) {
    $service = mockForgeServiceForSiteCreation(directory: '/public');

    $service->shouldReceive('getSiteName')
        ->once()
        ->andReturn($site['name']);

    $service->shouldReceive('createSite')
        ->once()
        ->with('111111', expectedSitePayload($site['name'], '/public'))
        ->andThrow(new ValidationException(
            message: implode(PHP_EOL, collect($expectedErrors)->flatten()->all()),
            statusCode: 422,
            errors: collect($expectedErrors)->flatten()->all(),
        ));

    expect(
        app(OrCreateNewSite::class)($service, fn ($service) => $service)
    )
        ->toBe($service);
})
    ->with('site', [
        'expected_errors' => [['First Error', 'Second Error']],
    ])
    ->throws(ValidationException::class);

test('it uses the configured directory as web_directory', function () {
    $service = mockForgeServiceForSiteCreation(directory: '/playground/public');
    $createdSite = fakeCreatedSite();

    $service->shouldReceive('getSiteName')
        ->once()
        ->andReturn('preview.harbor.test');

    $service->shouldReceive('createSite')
        ->once()
        ->with('111111', expectedSitePayload('preview.harbor.test', '/playground/public'))
        ->andReturn($createdSite);

    $service->shouldReceive('setSite')
        ->once()
        ->with($createdSite);

    $service->shouldReceive('getFormattedAliases')
        ->once()
        ->andReturn([]);

    expect(
        app(OrCreateNewSite::class)($service, fn ($service) => $service)
    )
        ->toBe($service);
});

test('it omits web_directory when directory is null', function () {
    $service = mockForgeServiceForSiteCreation(directory: null);
    $createdSite = fakeCreatedSite();

    $service->shouldReceive('getSiteName')
        ->once()
        ->andReturn('preview.harbor.test');

    $payload = expectedSitePayload('preview.harbor.test', '/public');
    unset($payload['web_directory']);

    $service->shouldReceive('createSite')
        ->once()
        ->with('111111', $payload)
        ->andReturn($createdSite);

    $service->shouldReceive('setSite')
        ->once()
        ->with($createdSite);

    $service->shouldReceive('getFormattedAliases')
        ->once()
        ->andReturn([]);

    expect(
        app(OrCreateNewSite::class)($service, fn ($service) => $service)
    )
        ->toBe($service);
});

test('it sends root_directory when configured', function () {
    $service = mockForgeServiceForSiteCreation(directory: '/public');
    $service->setting->rootDirectory = '/home/forge/preview.harbor.test/current';
    $createdSite = fakeCreatedSite();

    $service->shouldReceive('getSiteName')
        ->once()
        ->andReturn('preview.harbor.test');

    $payload = expectedSitePayload('preview.harbor.test', '/public');
    $payload = [
        ...array_slice($payload, 0, 6, true),
        'root_directory' => '/home/forge/preview.harbor.test/current',
        ...array_slice($payload, 6, null, true),
    ];

    $service->shouldReceive('createSite')
        ->once()
        ->with('111111', $payload)
        ->andReturn($createdSite);

    $service->shouldReceive('setSite')
        ->once()
        ->with($createdSite);

    $service->shouldReceive('getFormattedAliases')
        ->once()
        ->andReturn([]);

    expect(
        app(OrCreateNewSite::class)($service, fn ($service) => $service)
    )->toBe($service);
});

test('it includes custom deploy key pair when provided', function () {
    $service = mockForgeServiceForSiteCreation(directory: '/public');
    $createdSite = fakeCreatedSite();

    $service->setting->deployKeyPublic = 'ssh-ed25519 AAAA test';
    $service->setting->deployKeyPrivate = '-----BEGIN PRIVATE KEY-----';

    $service->shouldReceive('getSiteName')
        ->once()
        ->andReturn('preview.harbor.test');

    $payload = expectedSitePayload('preview.harbor.test', '/public');
    $payload['public_deploy_key'] = 'ssh-ed25519 AAAA test';
    $payload['private_deploy_key'] = '-----BEGIN PRIVATE KEY-----';

    $service->shouldReceive('createSite')
        ->once()
        ->with('111111', $payload)
        ->andReturn($createdSite);

    $service->shouldReceive('setSite')
        ->once()
        ->with($createdSite);

    $service->shouldReceive('getFormattedAliases')
        ->once()
        ->andReturn([]);

    expect(
        app(OrCreateNewSite::class)($service, fn ($service) => $service)
    )->toBe($service);
});

test('it creates the site on an on-forge.com domain using only the subdomain label', function () {
    $service = mockForgeServiceForSiteCreation(directory: '/public');
    $createdSite = fakeCreatedSite();

    $service->shouldReceive('usesOnForgeDomain')->andReturn(true);

    $service->shouldReceive('getSiteName')
        ->once()
        ->andReturn('harbor-test-abc123');

    $payload = expectedSitePayload('harbor-test-abc123', '/public');
    $payload['domain_mode'] = 'on-forge';

    $service->shouldReceive('createSite')
        ->once()
        ->with('111111', $payload)
        ->andReturn($createdSite);

    $service->shouldReceive('setSite')
        ->once()
        ->with($createdSite);

    $service->shouldReceive('getFormattedAliases')
        ->once()
        ->andReturn([]);

    expect(
        app(OrCreateNewSite::class)($service, fn ($service) => $service)
    )->toBe($service);
});

test('provisioning sets quick deploy only in the create-site payload', function (bool $quickDeploy) {
    configureForgeProvisioning(['quick_deploy' => $quickDeploy]);

    $mock = new MockClient([
        MockResponse::make(['data' => ['id' => '111111', 'type' => 'servers']]),
        MockResponse::make(['data' => []]),
        MockResponse::make(['data' => [
            'id' => '1',
            'type' => 'sites',
            'attributes' => [
                'name' => 'preview.harbor.test',
                'status' => 'installed',
                'repository' => 'acme/example',
            ],
        ]], 201),
        MockResponse::make([], 202),
    ]);
    $connector = new ForgeConnector('token');
    $connector->withMockClient($mock);

    $this->app->instance(ForgeClient::class, new SaloonForgeClient($connector, new CursorPaginator, 'my-org'));

    $this->artisan('provision')->assertExitCode(0);

    $mock->assertSentInOrder([
        fn (Request $request) => $request->getMethod() === Method::GET
            && $request->resolveEndpoint() === '/orgs/my-org/servers/111111',
        fn (Request $request) => $request->getMethod() === Method::GET
            && $request->resolveEndpoint() === '/orgs/my-org/servers/111111/sites',
        fn (Request $request) => $request->getMethod() === Method::POST
            && $request->resolveEndpoint() === '/orgs/my-org/servers/111111/sites'
            && $request->body()->all()['push_to_deploy'] === $quickDeploy,
        fn (Request $request) => $request->getMethod() === Method::POST
            && $request->resolveEndpoint() === '/orgs/my-org/servers/111111/sites/1/deployments',
    ]);
    $mock->assertNotSent(fn (Request $request, Response $response) => str_contains(
        $response->getPsrRequest()->getUri()->getPath(), 'push-to-deploy'
    ));
})->with([
    'quick deploy enabled' => [true],
    'quick deploy disabled' => [false],
]);

test('provisioning warns only when an existing site has no repository', function (?string $repository) {
    configureForgeProvisioning();

    $mock = new MockClient([
        MockResponse::make(['data' => ['id' => '111111', 'type' => 'servers']]),
        MockResponse::make(['data' => [[
            'id' => '1',
            'type' => 'sites',
            'attributes' => [
                'name' => 'preview.harbor.test',
                'status' => 'installed',
                'repository' => $repository,
            ],
        ]]]),
        MockResponse::make([], 202),
    ]);
    $connector = new ForgeConnector('token');
    $connector->withMockClient($mock);

    $this->app->instance(ForgeClient::class, new SaloonForgeClient($connector, new CursorPaginator, 'my-org'));

    $output = new BufferedOutput;

    try {
        expect(app(Kernel::class)->call('provision', [], $output))->toBe(0);
    } finally {
        renderUsing(null);
    }

    $output = preg_replace('/\s+/', ' ', $output->fetch());

    expect($output)->toContain('Provisioning complete!')
        ->and(str_contains($output, 'WARNING'))->toBe($repository === null)
        ->and(str_contains($output, 'Automatic repository installation for existing sites is not available on the new Forge API yet.'))
        ->toBe($repository === null);

    $mock->assertSentInOrder([
        '*/orgs/my-org/servers/111111',
        '*/orgs/my-org/servers/111111/sites',
        fn (Request $request) => $request->getMethod() === Method::POST
            && $request->resolveEndpoint() === '/orgs/my-org/servers/111111/sites/1/deployments',
    ]);
})->with([
    'without a repository' => [null],
    'with a repository' => ['acme/example'],
]);

function configureForgeProvisioning(array $overrides = []): void
{
    config()->set('forge', array_replace([
        'token' => 'token',
        'organization' => 'my-org',
        'server' => '111111',
        'domain' => 'harbor.test',
        'aliases' => null,
        'git_provider' => 'github',
        'git_api_provider' => null,
        'git_token' => null,
        'repository' => 'acme/example',
        'branch' => 'main',
        'subdomain_name' => 'preview',
        'subdomain_pattern' => null,
        'environment_url' => null,
        'project_type' => 'php',
        'php_version' => 'php82',
        'directory' => '/public',
        'quick_deploy' => false,
        'deploy_key' => false,
        'deploy_key_public' => null,
        'deploy_key_private' => null,
        'site_isolation_required' => false,
        'db_creation_required' => false,
        'ssl_required' => false,
        'wait_on_deploy' => false,
        'job_scheduler_required' => false,
        'git_comment_enabled' => false,
        'slack_announcement_enabled' => false,
        'inertia_ssr_enabled' => false,
        'webhook_url' => null,
        'queue_workers' => null,
        'daemons' => null,
        'timeout_seconds' => 30,
    ], $overrides));
}

function mockForgeServiceForSiteCreation(?string $directory): ForgeService
{
    $service = mock(ForgeService::class);
    $setting = Mockery::mock(ForgeSetting::class);
    $setting->server = '111111';
    $setting->projectType = 'php';
    $setting->phpVersion = 'php82';
    $setting->directory = $directory;
    $setting->rootDirectory = null;
    $setting->gitProvider = 'github';
    $setting->repository = 'acme/example';
    $setting->repositoryUrl = null;
    $setting->branch = 'main';
    $setting->quickDeploy = false;
    $setting->deployKey = false;
    $setting->deployKeyPublic = null;
    $setting->deployKeyPrivate = null;
    $setting->nginxTemplate = null;
    $setting->siteIsolationRequired = false;
    $service->setting = $setting;
    $service->site = null;
    $service->shouldReceive('usesOnForgeDomain')->andReturn(false)->byDefault();

    return $service;
}

function expectedSitePayload(string $name, string $webDirectory): array
{
    return [
        'type' => 'php',
        'domain_mode' => 'custom',
        'name' => $name,
        'www_redirect_type' => 'none',
        'allow_wildcard_subdomains' => false,
        'php_version' => 'php82',
        'web_directory' => $webDirectory,
        'source_control_provider' => 'github',
        'repository' => 'acme/example',
        'branch' => 'main',
        'push_to_deploy' => false,
    ];
}

function fakeCreatedSite(): ForgeSiteData
{
    return new ForgeSiteData(
        id: 1,
        name: 'preview.harbor.test',
        status: null,
        username: 'forge',
        repository: null,
        webDirectory: null,
        rootDirectory: null,
        directory: null,
        deploymentUrl: null,
    );
}
