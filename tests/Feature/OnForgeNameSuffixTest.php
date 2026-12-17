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

function suffixSetting(?string $subdomainName = 'pr-42'): ForgeSetting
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

function suffixService(MockClient $mock, ?string $subdomainName = 'pr-42'): ForgeService
{
    $connector = new ForgeConnector('token');
    $connector->withMockClient($mock);

    return new ForgeService(
        suffixSetting($subdomainName),
        new SaloonForgeClient($connector, new CursorPaginator, 'my-org'),
    );
}

function suffixedSiteResource(int $id, string $name, string $status = 'installed'): array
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

test('it always creates on-forge sites with the suffixed name', function () {
    $suffix = suffixService(new MockClient([]))->getSuffixedSubdomain();

    $mock = new MockClient([
        '*/servers/111111/sites' => MockResponse::make(['data' => suffixedSiteResource(7, $suffix)], 201),
    ]);
    $service = suffixService($mock);

    app(OrCreateNewSite::class)($service, fn ($service) => $service);

    expect(sentSiteNames($mock))->toBe([$suffix])
        ->and($suffix)->toMatch('/^pr-42-[0-9a-f]{6}$/')
        ->and($service->site->name)->toBe($suffix)
        ->and($service->getSiteLink())->toBe("https://{$suffix}.on-forge.com");
});

test('it fails with a clear message when the suffixed name is taken, without retrying', function () {
    $suffix = suffixService(new MockClient([]))->getSuffixedSubdomain();

    $mock = new MockClient([
        MockResponse::make(NAME_TAKEN_RESPONSE, 422),
    ]);
    $service = suffixService($mock);

    try {
        app(OrCreateNewSite::class)($service, fn ($service) => $service);
        $this->fail('Expected a ForgeValidationException.');
    } catch (ForgeValidationException $e) {
        expect($e->getMessage())->toBe(
            "The on-forge.com name '{$suffix}' is already taken by another Forge site. Set SUBDOMAIN_NAME to a different value."
        );
    }

    expect(sentSiteNames($mock))->toHaveCount(1)
        ->and($service->site)->toBeNull();
});

test('it passes other validation errors through unchanged', function () {
    $mock = new MockClient([
        MockResponse::make([
            'message' => 'The php version is invalid.',
            'errors' => ['php_version' => ['The php version is invalid.']],
        ], 422),
    ]);
    $service = suffixService($mock);

    expect(fn () => app(OrCreateNewSite::class)($service, fn ($service) => $service))
        ->toThrow(ForgeValidationException::class, 'php version is invalid');
});

test('custom domains keep the plain full domain and are never suffixed', function () {
    $mock = new MockClient([
        MockResponse::make(NAME_TAKEN_RESPONSE, 422),
    ]);
    $service = suffixService($mock);
    $service->setting->domain = 'harbor.test';

    expect($service->getSiteName())->toBe('pr-42.harbor.test');

    expect(fn () => app(OrCreateNewSite::class)($service, fn ($service) => $service))
        ->toThrow(ForgeValidationException::class, 'The provided name is unavailable.');

    expect(sentSiteNames($mock))->toBe(['pr-42.harbor.test']);
});

test('the suffix is stable, lowercase and depends on server, repository and label', function () {
    $mock = new MockClient([]);

    $a = suffixService($mock, 'PR-42')->getSuffixedSubdomain();

    expect($a)->toBe(suffixService($mock, 'pr-42')->getSuffixedSubdomain())
        ->and($a)->toBe(suffixService($mock, 'PR-42')->getSuffixedSubdomain())
        ->and($a)->toBe('pr-42-'.substr(sha1('111111|acme/example|pr-42'), 0, 6));

    $other = suffixService($mock, 'pr-42');
    $other->setting->server = '222222';
    expect($other->getSuffixedSubdomain())->not->toBe($a);

    $other = suffixService($mock, 'pr-42');
    $other->setting->repository = 'acme/other';
    expect($other->getSuffixedSubdomain())->not->toBe($a);
});

test('it truncates a long label so the suffixed name fits in one 63 character DNS label', function () {
    $suffix = suffixService(new MockClient([]), str_repeat('a', 70))->getSuffixedSubdomain();

    expect(strlen($suffix))->toBe(63)
        ->and($suffix)->toMatch('/^a{56}-[0-9a-f]{6}$/');
});

test('it does not leave a double hyphen when truncation ends on a hyphen', function () {
    $suffix = suffixService(new MockClient([]), str_repeat('a', 55).'-bbbbbbbb')->getSuffixedSubdomain();

    expect($suffix)->toMatch('/^a{55}-[0-9a-f]{6}$/')
        ->and($suffix)->not->toContain('--');
});

test('provision re-runs reuse the existing suffixed site', function () {
    $suffix = suffixService(new MockClient([]))->getSuffixedSubdomain();

    $mock = new MockClient([
        '*/servers/111111/sites*' => MockResponse::make(['data' => [
            suffixedSiteResource(1, 'pr-42'),
            suffixedSiteResource(2, $suffix),
        ]]),
    ]);
    $service = suffixService($mock);

    app(FindSite::class)($service, fn ($service) => $service);

    expect($service->site?->id)->toBe('2');

    // OrCreateNewSite then leaves the existing site alone.
    app(OrCreateNewSite::class)($service, fn ($service) => $service);

    expect(sentSiteNames($mock))->toBe([])
        ->and($service->site->id)->toBe('2');
});

test('teardown finds the suffixed site by its full on-forge host name', function () {
    $suffix = suffixService(new MockClient([]))->getSuffixedSubdomain();

    $mock = new MockClient([
        '*/servers/111111/sites*' => MockResponse::make(['data' => [
            suffixedSiteResource(5, "{$suffix}.on-forge.com"),
        ]]),
    ]);
    $service = suffixService($mock);

    $result = app(FindSiteOrFail::class)($service, fn ($service) => 'continued');

    expect($result)->toBe('continued')
        ->and($service->site?->id)->toBe('5');
});

test('a plain-named site and a site with an unrelated suffix are not matched', function (string $name) {
    $mock = new MockClient([
        '*/servers/111111/sites*' => MockResponse::make(['data' => [
            suffixedSiteResource(1, $name),
        ]]),
    ]);

    expect(suffixService($mock)->findSite('111111'))->toBeNull();
})->with([
    'plain name' => ['pr-42'],
    'plain full host' => ['pr-42.on-forge.com'],
    'unrelated suffix' => ['pr-42-ffffff'],
]);

test('the deploy key title and FORGE_ALIASES stay on the plain label', function () {
    $service = suffixService(new MockClient([]));
    $service->setting->aliases = 'preview.example.com';

    expect($service->getDeployKeyTitle())->toBe('Preview deploy key pr-42.on-forge.com')
        ->and($service->getFormattedAliases())->toBe(['pr-42.preview.example.com']);
});
