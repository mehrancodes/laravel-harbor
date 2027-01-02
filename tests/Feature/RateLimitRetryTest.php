<?php

use App\Services\Forge\Api\Exceptions\ForgeApiException;
use App\Services\Forge\Api\ForgeConnector;
use App\Services\Forge\Api\SaloonForgeClient;
use App\Services\Forge\Api\Support\CursorPaginator;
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

test('the setting defaults to 3 and rejects a negative number', function () {
    expect(config('forge.rate_limit_retries'))->toBe(3);

    config(['forge.rate_limit_retries' => -1]);
    expect(fn () => new \App\Services\Forge\ForgeSetting)->toThrow(\App\Services\Forge\Exceptions\ValidationException::class);
});
