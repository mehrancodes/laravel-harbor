<?php

use App\Services\Forge\Api\Exceptions\ForgeApiException;
use App\Services\Forge\Api\ForgeConnector;
use App\Services\Forge\Api\SaloonForgeClient;
use App\Services\Forge\Api\Support\CursorPaginator;
use App\Services\Forge\Exceptions\ValidationException;
use App\Services\Forge\ForgeSetting;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

function rateLimitClient(array $responses, int ...$retries): array
{
    $mock = new MockClient($responses);
    $connector = new ForgeConnector('token');
    $connector->withMockClient($mock);

    return [new SaloonForgeClient($connector, new CursorPaginator, 'my-org', ...$retries), $mock];
}

$limited = fn (?int $after = 7) => MockResponse::make(['message' => 'Too Many Requests.'], 429, $after === null ? [] : ['Retry-After' => (string) $after]);
$server = fn () => MockResponse::make(['data' => ['id' => '1', 'type' => 'servers', 'attributes' => ['name' => 'a', 'slug' => 'a']]]);

test('a 429 is retried after the Retry-After seconds', function () use ($limited, $server) {
    Sleep::fake();
    [$client, $mock] = rateLimitClient([$limited(), $server()]);

    expect($client->getServer(1)->id)->toBe('1');

    Sleep::assertSleptTimes(1);
    Sleep::assertSequence([Sleep::for(7)->seconds()]);
    $mock->assertSentCount(2);
});

test('a missing Retry-After waits 60 seconds', function () use ($limited, $server) {
    Sleep::fake();
    [$client] = rateLimitClient([$limited(null), $server()]);

    $client->getServer(1);

    Sleep::assertSequence([Sleep::for(60)->seconds()]);
});

test('it gives up after 3 retries and fails as before', function () use ($limited) {
    Sleep::fake();
    [$client, $mock] = rateLimitClient([$limited(), $limited(), $limited(), $limited()]);

    expect(fn () => $client->getServer(1))->toThrow(ForgeApiException::class, 'Too Many Requests.');

    Sleep::assertSleptTimes(3);
    $mock->assertSentCount(4);
});

test('the retry count can be changed', function () use ($limited) {
    Sleep::fake();
    [$client, $mock] = rateLimitClient([$limited(), $limited(), $limited()], 2);

    expect(fn () => $client->getServer(1))->toThrow(ForgeApiException::class);

    Sleep::assertSleptTimes(2);
    $mock->assertSentCount(3);
});

test('0 retries means no retry and no sleep', function () use ($limited) {
    Sleep::fake();
    [$client, $mock] = rateLimitClient([$limited()], 0);

    expect(fn () => $client->getServer(1))->toThrow(ForgeApiException::class);

    Sleep::assertNeverSlept();
    $mock->assertSentCount(1);
});

test('other errors are not retried', function (int $status) {
    Sleep::fake();
    [$client, $mock] = rateLimitClient([MockResponse::make(['message' => 'nope'], $status)]);

    expect(fn () => $client->getServer(1))->toThrow(ForgeApiException::class, 'nope');

    Sleep::assertNeverSlept();
    $mock->assertSentCount(1);
})->with([500, 422]);

// Everything else the settings require, so that only the retry count can fail.
$setting = function (mixed $retries) {
    config([
        'forge.token' => 'token',
        'forge.organization' => 'my-org',
        'forge.server' => '1',
        'forge.repository' => 'owner/app',
        'forge.branch' => 'main',
        'forge.domain' => 'example.test',
        'forge.git_comment_enabled' => false,
        'forge.rate_limit_retries' => $retries,
    ]);

    return new ForgeSetting;
};

test('the setting defaults to 3', function () {
    expect(config('forge.rate_limit_retries'))->toBe(3);
});

test('a blank retry count keeps the default of 3', function (?string $blank) use ($setting) {
    expect($setting($blank)->rateLimitRetries)->toBe(3);
})->with(['empty' => '', 'spaces' => '  ', 'null' => null]);

test('a retry count of 0 is kept', function () use ($setting) {
    expect($setting('0')->rateLimitRetries)->toBe('0');
});

test('a negative retry count is rejected', function () use ($setting) {
    expect(fn () => $setting(-1))
        ->toThrow(ValidationException::class, 'rate limit retries');
});
