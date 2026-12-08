<?php

use App\Actions\Forge\UpdateForgeEnvironmentVariables;
use App\Services\Forge\Api\ForgeClient;
use App\Services\Forge\Data\ForgeSiteData;
use App\Services\Forge\ForgeService;
use App\Services\Forge\ForgeSetting;
use App\Services\Forge\Pipeline\ObtainLetsEncryptCertification;

function onForgeSetting(?string $domain, ?string $subdomainName = null, string $branch = 'Feature_Login-Page'): ForgeSetting
{
    $setting = Mockery::mock(ForgeSetting::class);
    $setting->server = '111111';
    $setting->domain = $domain;
    $setting->subdomainName = $subdomainName;
    $setting->subdomainPattern = null;
    $setting->branch = $branch;
    $setting->environmentUrl = null;
    $setting->sslRequired = false;

    return $setting;
}

function onForgeSite(string $name, ?string $url = null, int $id = 1): ForgeSiteData
{
    return new ForgeSiteData(
        id: $id,
        name: $name,
        status: 'installed',
        username: 'forge',
        repository: null,
        webDirectory: null,
        rootDirectory: null,
        directory: null,
        deploymentUrl: null,
        url: $url,
    );
}

test('it enables on-forge mode when the domain is empty or on-forge.com', function (?string $domain, bool $expected) {
    $service = new ForgeService(onForgeSetting($domain), Mockery::mock(ForgeClient::class));

    expect($service->usesOnForgeDomain())->toBe($expected);
})->with([
    'null' => [null, true],
    'empty string' => ['', true],
    'on-forge.com' => ['on-forge.com', true],
    'on-forge.com uppercase with spaces' => [' On-Forge.com ', true],
    'custom domain' => ['harbor.test', false],
]);

test('it uses the suffixed subdomain label as the site name in on-forge mode', function () {
    $service = new ForgeService(onForgeSetting(null), Mockery::mock(ForgeClient::class));
    $suffixed = $service->getSuffixedSubdomain();

    expect($service->getSubdomain())->toBe('feature-login-page')
        ->and($suffixed)->toMatch('/^feature-login-page-[0-9a-f]{6}$/')
        ->and($service->getSiteName())->toBe($suffixed)
        ->and($service->getFormattedDomainName())->toBe('feature-login-page.on-forge.com');
});

test('it prefers SUBDOMAIN_NAME as the on-forge label', function () {
    $service = new ForgeService(onForgeSetting('on-forge.com', 'pr-42'), Mockery::mock(ForgeClient::class));

    $suffixed = $service->getSuffixedSubdomain();

    expect($service->getSubdomain())->toBe('pr-42')
        ->and($suffixed)->toMatch('/^pr-42-[0-9a-f]{6}$/')
        ->and($service->getSiteName())->toBe($suffixed);
});

test('it keeps using the full domain as the site name in custom mode', function () {
    $service = new ForgeService(onForgeSetting('harbor.test', 'pr-42'), Mockery::mock(ForgeClient::class));

    expect($service->getSiteName())->toBe('pr-42.harbor.test')
        ->and($service->getFormattedDomainName())->toBe('pr-42.harbor.test');
});

test('it finds an on-forge site by its suffixed label or full on-forge host name', function (bool $fullHost) {
    $suffixed = (new ForgeService(onForgeSetting(null, 'pr-42'), Mockery::mock(ForgeClient::class)))->getSuffixedSubdomain();

    $client = Mockery::mock(ForgeClient::class);
    $client->shouldReceive('listSites')->with('111111')->andReturn([
        onForgeSite('pr-4.on-forge.com', id: 1),
        onForgeSite('pr-42.harbor.test', id: 2),
        onForgeSite($fullHost ? "{$suffixed}.on-forge.com" : $suffixed, id: 3),
    ]);

    $service = new ForgeService(onForgeSetting(null, 'pr-42'), $client);

    expect($service->findSite('111111')?->id)->toBe(3);
})->with([
    'label' => [false],
    'full host' => [true],
]);

test('it does not match custom domain sites in on-forge mode', function () {
    $client = Mockery::mock(ForgeClient::class);
    $client->shouldReceive('listSites')->with('111111')->andReturn([
        onForgeSite('pr-42.harbor.test'),
        onForgeSite('pr-420.on-forge.com', id: 2),
    ]);

    $service = new ForgeService(onForgeSetting(null, 'pr-42'), $client);

    expect($service->findSite('111111'))->toBeNull();
});

test('it finds custom domain sites by exact domain as before', function () {
    $client = Mockery::mock(ForgeClient::class);
    $client->shouldReceive('listSites')->with('111111')->andReturn([
        onForgeSite('pr-42.on-forge.com'),
        onForgeSite('pr-42.harbor.test', id: 2),
    ]);

    $service = new ForgeService(onForgeSetting('harbor.test', 'pr-42'), $client);

    expect($service->findSite('111111')?->id)->toBe(2);
});

test('it builds an https link from the site url Forge returns in on-forge mode', function () {
    $service = new ForgeService(onForgeSetting(null, 'pr-42'), Mockery::mock(ForgeClient::class));
    $service->setSite(onForgeSite('pr-42.on-forge.com', url: 'http://pr-42.on-forge.com'));

    expect($service->getSiteLink())->toBe('https://pr-42.on-forge.com');
});

test('it builds an https on-forge link from the site name when no url is returned', function (string $siteName) {
    $service = new ForgeService(onForgeSetting(null, 'pr-42'), Mockery::mock(ForgeClient::class));
    $service->setSite(onForgeSite($siteName));

    expect($service->getSiteLink())->toBe('https://pr-42.on-forge.com');
})->with(['pr-42', 'pr-42.on-forge.com']);

test('it still prefers the explicit environment URL in on-forge mode', function () {
    $setting = onForgeSetting(null, 'pr-42');
    $setting->environmentUrl = 'https://preview.example.com';

    $service = new ForgeService($setting, Mockery::mock(ForgeClient::class));
    $service->setSite(onForgeSite('pr-42.on-forge.com'));

    expect($service->getSiteLink())->toBe('https://preview.example.com');
});

test('it skips Let\'s Encrypt in on-forge mode', function () {
    $setting = onForgeSetting(null, 'pr-42');
    $setting->sslRequired = true;

    $client = Mockery::mock(ForgeClient::class);
    $client->shouldNotReceive('listDomains');
    $client->shouldNotReceive('enableLetsEncrypt');

    $service = new ForgeService($setting, $client);
    $service->setSite(onForgeSite('pr-42.on-forge.com'));
    $service->markSiteAsNewlyMade();

    expect(app(ObtainLetsEncryptCertification::class)($service, fn ($service) => $service))->toBe($service);
});

test('it sets APP_URL to the https on-forge link', function () {
    $setting = onForgeSetting(null, 'pr-42');
    $setting->envKeys = 'APP_ENV=preview';

    $client = Mockery::mock(ForgeClient::class);
    $client->shouldReceive('getSiteEnvironment')->with('111111', 1)->andReturn("APP_ENV=local\nAPP_URL=http://localhost\n");
    $client->shouldReceive('updateSiteEnvironment')
        ->once()
        ->with('111111', 1, Mockery::on(fn (string $content) => str_contains($content, 'APP_URL=https://pr-42.on-forge.com')
            && str_contains($content, 'APP_ENV=preview')))
        ->andReturnNull();

    $service = new ForgeService($setting, $client);
    $service->setSite(onForgeSite('pr-42.on-forge.com'));

    expect(app(UpdateForgeEnvironmentVariables::class)->handle($service))->toBeTrue();
});
