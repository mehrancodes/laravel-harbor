<?php

use App\Services\Forge\Api\ForgeConnector;
use App\Services\Forge\Api\SaloonForgeClient;
use App\Services\Forge\Api\Support\CursorPaginator;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

function saloonForgeClientWith(MockClient $mock): SaloonForgeClient
{
    $connector = new ForgeConnector('token');
    $connector->withMockClient($mock);

    return new SaloonForgeClient($connector, new CursorPaginator, 'my-org');
}

test('it resolves the queued site command from command history after an empty 202 response', function () {
    Sleep::fake();

    $mock = new MockClient([
        MockResponse::make('', 202),
        MockResponse::make([
            'data' => [
                [
                    'id' => '100',
                    'type' => 'commands',
                    'attributes' => [
                        'command' => 'other command',
                        'status' => 'finished',
                        'exit_code' => 0,
                    ],
                ],
                [
                    'id' => '101',
                    'type' => 'commands',
                    'attributes' => [
                        'command' => 'echo hi',
                        'status' => 'waiting',
                        'exit_code' => null,
                    ],
                ],
            ],
        ]),
    ]);

    $client = saloonForgeClientWith($mock);

    $command = $client->runSiteCommand('1', '2', 'echo hi');

    expect($command->id)->toBe('101');
    expect($command->command)->toBe('echo hi');
    expect($command->status)->toBe('waiting');
});

test('it still accepts a JSON:API resource response from the command endpoint', function () {
    $mock = new MockClient([
        MockResponse::make([
            'data' => [
                'id' => '555',
                'type' => 'commands',
                'attributes' => [
                    'command' => 'echo hi',
                    'status' => 'running',
                    'exit_code' => null,
                ],
            ],
        ], 201),
    ]);

    $client = saloonForgeClientWith($mock);

    $command = $client->runSiteCommand('1', '2', 'echo hi');

    expect($command->id)->toBe('555');
    expect($command->status)->toBe('running');
});

test('it returns a raw string response body for command output', function () {
    $mock = new MockClient([
        MockResponse::make(['data' => 'raw command output'], 200),
    ]);

    $client = saloonForgeClientWith($mock);

    expect($client->getSiteCommandOutput('1', '2', '101'))->toBe('raw command output');
});

test('it returns attribute output for command output', function () {
    $mock = new MockClient([
        MockResponse::make([
            'data' => [
                'id' => '101',
                'type' => 'commands',
                'attributes' => [
                    'output' => 'attribute output',
                ],
            ],
        ], 200),
    ]);

    $client = saloonForgeClientWith($mock);

    expect($client->getSiteCommandOutput('1', '2', '101'))->toBe('attribute output');
});
