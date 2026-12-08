<?php

use App\Services\Forge\Api\Exceptions\ForgeValidationException;
use App\Services\Forge\Api\ForgeConnector;
use App\Services\Forge\Api\SaloonForgeClient;
use App\Services\Forge\Api\Support\CursorPaginator;
use App\Services\Forge\ForgeService;
use App\Services\Forge\ForgeSetting;
use App\Services\Forge\Pipeline\FindSite;
use App\Services\Forge\Pipeline\FindSiteOrFail;
use App\Services\Forge\Pipeline\OrCreateNewSite;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

const NAME_TAKEN_RESPONSE = [
    'message' => 'The provided name is unavailable.',
    'errors' => ['name' => ['The provided name is unavailable.']],
];

function fallbackSetting(?string $subdomainName = 'pr-42'): ForgeSetting
{
    $setting = Mockery::mock(ForgeSetting::class);
    $setting->server = '111111';
    $setting->domain = null;
    $setting->subdomainName = $subdomainName;
    $setting->subdomainPattern = null;
    $setting->branch = 'feature/login';
    $setting->environmentUrl = null;
    $setting->sslRequired = false;
    $setting->projectType = 'php';
    $setting->phpVersion = 'php84';
    $setting->directory = '/public';
    $setting->rootDirectory = null;
    $setting->gitProvider = 'github';
    $setting->repository = 'acme/example';
    $setting->repositoryUrl = null;
    $setting->quickDeploy = false;
    $setting->deployKey = false;
    $setting->deployKeyPublic = null;
    $setting->deployKeyPrivate = null;
    $setting->nginxTemplate = null;
    $setting->siteIsolationRequired = false;
    $setting->aliases = null;
    $setting->timeoutSeconds = 30;

    return $setting;
}

function fallbackService(MockClient $mock, ?string $subdomainName = 'pr-42'): ForgeService
{
    $connector = new ForgeConnector('token');
    $connector->withMockClient($mock);

    return new ForgeService(
        fallbackSetting($subdomainName),
        new SaloonForgeClient($connector, new CursorPaginator, 'my-org'),
    );
}

function forgeSiteResource(int $id, string $name, string $status = 'installed'): array
{
    return [
        'id' => (string) $id,
        'type' => 'sites',
        'attributes' => [
            'name' => $name,
            'status' => $status,
            'user' => 'forge',
            'url' => "http://{$name}.on-forge.com",
        ],
    ];
}

function sentSiteNames(MockClient $mock): array
{
    $names = [];

    foreach ($mock->getRecordedResponses() as $response) {
        $request = $response->getPendingRequest();

        if ($request->getMethod()->value === 'POST') {
            $names[] = $request->body()->all()['name'];
        }
    }

    return $names;
}

test('it creates the site with the plain on-forge name when it is free', function () {
    $mock = new MockClient([
        '*/servers/111111/sites' => MockResponse::make(['data' => forgeSiteResource(7, 'pr-42')], 201),
    ]);
    $service = fallbackService($mock);

    app(OrCreateNewSite::class)($service, fn ($service) => $service);

    expect(sentSiteNames($mock))->toBe(['pr-42'])
        ->and($service->site->name)->toBe('pr-42')
        ->and($service->getSiteLink())->toBe('https://pr-42.on-forge.com');
});

test('it retries once with the deterministic fallback name when the plain name is taken', function () {
    $fallback = fallbackService(new MockClient([]))->getFallbackSubdomain();

    // Forge reports the name it was given.
    $mock = new MockClient([
        MockResponse::make(NAME_TAKEN_RESPONSE, 422),
        MockResponse::make(['data' => forgeSiteResource(8, $fallback)], 201),
    ]);
    $service = fallbackService($mock);

    app(OrCreateNewSite::class)($service, fn ($service) => $service);

    expect(sentSiteNames($mock))->toBe(['pr-42', $fallback])
        ->and($fallback)->toMatch('/^pr-42-[0-9a-f]{6}$/')
        ->and($service->site->name)->toBe($fallback)
        ->and($service->siteNewlyMade)->toBeTrue()
        // Downstream (APP_URL, PR comment, outputs) uses the site that was really created.
        ->and($service->getSiteLink())->toBe("https://{$fallback}.on-forge.com");
});

test('it fails with a clear message when the fallback name is taken as well', function () {
    $mock = new MockClient([
        MockResponse::make(NAME_TAKEN_RESPONSE, 422),
        MockResponse::make(NAME_TAKEN_RESPONSE, 422),
    ]);
    $service = fallbackService($mock);
    $fallback = $service->getFallbackSubdomain();

    try {
        app(OrCreateNewSite::class)($service, fn ($service) => $service);
        $this->fail('Expected a ForgeValidationException.');
    } catch (ForgeValidationException $e) {
        expect($e->getMessage())->toBe(
            "The on-forge.com name 'pr-42' (and fallback '{$fallback}') is already taken by another Forge site. Set SUBDOMAIN_NAME to a different value."
        );
    }

    expect(sentSiteNames($mock))->toHaveCount(2)
        ->and($service->site)->toBeNull();
});

test('it does not retry on other validation errors', function () {
    $mock = new MockClient([
        MockResponse::make([
            'message' => 'The php version is invalid.',
            'errors' => ['php_version' => ['The php version is invalid.']],
        ], 422),
    ]);
    $service = fallbackService($mock);

    expect(fn () => app(OrCreateNewSite::class)($service, fn ($service) => $service))
        ->toThrow(ForgeValidationException::class, 'php version is invalid');

    expect(sentSiteNames($mock))->toHaveCount(1);
});

test('it never retries for custom domains', function () {
    $mock = new MockClient([
        MockResponse::make(NAME_TAKEN_RESPONSE, 422),
    ]);
    $service = fallbackService($mock);
    $service->setting->domain = 'harbor.test';

    expect(fn () => app(OrCreateNewSite::class)($service, fn ($service) => $service))
        ->toThrow(ForgeValidationException::class);

    expect(sentSiteNames($mock))->toBe(['pr-42.harbor.test']);
});

test('the fallback name is stable, lowercase and depends on server, repository and label', function () {
    $mock = new MockClient([]);

    $a = fallbackService($mock, 'PR-42')->getFallbackSubdomain();

    expect($a)->toBe(fallbackService($mock, 'pr-42')->getFallbackSubdomain())
        ->and($a)->toBe(fallbackService($mock, 'PR-42')->getFallbackSubdomain())
        ->and($a)->toBe('pr-42-'.substr(sha1('111111|acme/example|pr-42'), 0, 6));

    $other = fallbackService($mock, 'pr-42');
    $other->setting->server = '222222';
    expect($other->getFallbackSubdomain())->not->toBe($a);

    $other = fallbackService($mock, 'pr-42');
    $other->setting->repository = 'acme/other';
    expect($other->getFallbackSubdomain())->not->toBe($a);
});

test('it truncates a long label so the fallback fits in one 63 character DNS label', function () {
    $label = str_repeat('a', 70);
    $service = fallbackService(new MockClient([]), $label);

    $fallback = $service->getFallbackSubdomain();

    expect(strlen($fallback))->toBe(63)
        ->and($fallback)->toStartWith(str_repeat('a', 56).'-')
        ->and($fallback)->toMatch('/^a{56}-[0-9a-f]{6}$/');
});

test('it does not leave a double hyphen when truncation ends on a hyphen', function () {
    $label = str_repeat('a', 55).'-bbbbbbbb';
    $fallback = fallbackService(new MockClient([]), $label)->getFallbackSubdomain();

    expect($fallback)->toMatch('/^a{55}-[0-9a-f]{6}$/')
        ->and($fallback)->not->toContain('--');
});

test('provision re-runs reuse a site that was created with the fallback name', function () {
    $service = fallbackService(new MockClient([]));
    $fallback = $service->getFallbackSubdomain();

    $mock = new MockClient([
        '*/servers/111111/sites*' => MockResponse::make(['data' => [
            forgeSiteResource(1, 'pr-420'),
            forgeSiteResource(2, $fallback),
        ]]),
    ]);
    $service = fallbackService($mock);

    app(FindSite::class)($service, fn ($service) => $service);

    expect($service->site?->id)->toBe('2');

    // OrCreateNewSite then leaves the existing site alone.
    app(OrCreateNewSite::class)($service, fn ($service) => $service);

    expect(sentSiteNames($mock))->toBe([])
        ->and($service->site->id)->toBe('2');
});

test('teardown finds a site that was created with the fallback name', function () {
    $fallback = fallbackService(new MockClient([]))->getFallbackSubdomain();

    $mock = new MockClient([
        '*/servers/111111/sites*' => MockResponse::make(['data' => [
            forgeSiteResource(5, "{$fallback}.on-forge.com"),
        ]]),
    ]);
    $service = fallbackService($mock);

    $result = app(FindSiteOrFail::class)($service, fn ($service) => 'continued');

    expect($result)->toBe('continued')
        ->and($service->site?->id)->toBe('5');
});

test('an existing site with the plain name is reused and wins over a fallback-named one', function () {
    $fallback = fallbackService(new MockClient([]))->getFallbackSubdomain();

    $mock = new MockClient([
        '*/servers/111111/sites*' => MockResponse::make(['data' => [
            forgeSiteResource(2, $fallback),
            forgeSiteResource(1, 'pr-42'),
        ]]),
    ]);
    $service = fallbackService($mock);

    expect($service->findSite('111111')?->id)->toBe('1');
});

test('a site with an unrelated hash suffix is not matched', function () {
    $mock = new MockClient([
        '*/servers/111111/sites*' => MockResponse::make(['data' => [
            forgeSiteResource(1, 'pr-42-ffffff'),
        ]]),
    ]);

    expect(fallbackService($mock)->findSite('111111'))->toBeNull();
});

test('the deploy key title stays tied to the plain name', function () {
    $service = fallbackService(new MockClient([]));

    expect($service->getDeployKeyTitle())->toBe('Preview deploy key pr-42.on-forge.com');
});
