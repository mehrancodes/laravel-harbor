<?php

use App\Services\Forge\Api\Exceptions\ForgeValidationException as ValidationException;
use App\Services\Forge\Data\ForgeSiteData;
use App\Services\Forge\ForgeService;
use App\Services\Forge\ForgeSetting;
use App\Services\Forge\Pipeline\OrCreateNewSite;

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
