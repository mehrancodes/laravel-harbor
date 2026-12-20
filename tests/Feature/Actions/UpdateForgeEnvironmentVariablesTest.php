<?php

use App\Actions\Forge\UpdateForgeEnvironmentVariables;
use App\Services\Forge\Api\ForgeClient;
use App\Services\Forge\Data\ForgeSiteData;
use App\Services\Forge\ForgeService;
use App\Services\Forge\ForgeSetting;

function envService(string $siteEnv, bool $keepExisting, bool $newlyMade, string $envKeys, ?string &$written = null): ForgeService
{
    $setting = Mockery::mock(ForgeSetting::class);
    $setting->server = '111111';
    $setting->envKeys = $envKeys;
    $setting->envKeepExisting = $keepExisting;
    $setting->sslRequired = false;
    $setting->domain = 'harbor.test';

    $client = Mockery::mock(ForgeClient::class);
    $client->shouldReceive('getSiteEnvironment')->andReturn($siteEnv);
    $client->shouldReceive('updateSiteEnvironment')
        ->andReturnUsing(function ($server, $site, string $content) use (&$written) {
            $written = $content;
        });

    $service = new ForgeService($setting, $client);
    $service->setSite(new ForgeSiteData(
        id: 1, name: 'harbor.test', status: 'installed', username: 'forge', repository: null,
        webDirectory: null, rootDirectory: null, directory: null, deploymentUrl: null,
    ));
    $service->siteNewlyMade = $newlyMade;

    return $service;
}

it('overwrites existing values by default, as before', function () {
    $service = envService("APP_ENV=local\nAPP_DEBUG=true\n", false, false, "APP_ENV=staging\nAPP_DEBUG=0", $written);

    expect(app(UpdateForgeEnvironmentVariables::class)->handle($service))->toBeTrue()
        ->and($written)->toBe("APP_ENV=staging\nAPP_DEBUG=0\n");
});

it('keeps existing values and adds the missing ones when asked to', function () {
    $service = envService("APP_ENV=production\nAPP_DEBUG=true\n", true, false, "APP_ENV=staging\nAPP_DEBUG=0\nNEW_KEY=1", $written);

    expect(app(UpdateForgeEnvironmentVariables::class)->handle($service))->toBeTrue()
        ->and($written)->toBe("APP_ENV=production\nAPP_DEBUG=true\nNEW_KEY=1\n");
});

it('fills in keys that are empty or only commented out', function () {
    $service = envService("STRIPE_KEY=\nEMPTY=\"\"\n# MAIL_HOST=old\nAPP_ENV=local\n", true, false, "STRIPE_KEY=sk_test\nEMPTY=x\nMAIL_HOST=smtp\nAPP_ENV=staging", $written);

    app(UpdateForgeEnvironmentVariables::class)->handle($service);

    expect($written)->toBe("STRIPE_KEY=sk_test\nEMPTY=x\n# MAIL_HOST=old\nAPP_ENV=local\nMAIL_HOST=smtp\n");
});

it('does not touch the site when every key already has a value', function () {
    $service = envService("APP_ENV=production\n", true, false, 'APP_ENV=staging', $written);

    expect(app(UpdateForgeEnvironmentVariables::class)->handle($service))->toBeFalse()
        ->and($written)->toBeNull();
});

it('still applies everything on a newly created site', function () {
    $service = envService("APP_ENV=local\nAPP_DEBUG=true\n", true, true, "APP_ENV=staging\nAPP_DEBUG=0", $written);

    expect(app(UpdateForgeEnvironmentVariables::class)->handle($service))->toBeTrue()
        ->and($written)->toBe("APP_ENV=staging\nAPP_DEBUG=0\n");
});

it('keeps an existing multiline value and a value with a semicolon intact', function () {
    $source = "KEY=\"l1\nl2;x\"\nLIST=a;b\nAPP_ENV=local\n";
    $service = envService($source, true, false, "KEY=new\nLIST=new\nOTHER=1", $written);

    app(UpdateForgeEnvironmentVariables::class)->handle($service);

    expect($written)->toBe($source."OTHER=1\n");
});
