<?php

use App\Services\Forge\Api\ForgeClient;
use App\Services\Forge\Data\ForgeSiteData;
use App\Services\Forge\ForgeService;
use App\Services\Forge\ForgeSetting;

function databaseFromEnv(string $env): array
{
    $setting = Mockery::mock(ForgeSetting::class);
    $setting->server = '111111';

    $client = Mockery::mock(ForgeClient::class);
    $client->shouldReceive('getSiteEnvironment')->andReturn($env);

    $service = new ForgeService($setting, $client);
    $service->site = new ForgeSiteData(
        id: 1, name: 'x.test', status: 'installed', username: 'forge', repository: null,
        webDirectory: null, rootDirectory: null, directory: null, deploymentUrl: null, url: null,
    );

    return $service->databaseFromSiteEnvironment();
}

test('it reads the database credentials from the site environment', function (string $env, array $expected) {
    expect(databaseFromEnv($env))->toEqual($expected);
})->with([
    'plain values' => ["DB_USERNAME=forge\nDB_PASSWORD=secret\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=app\nAPP_ENV=production\n", [
        'DB_USERNAME' => 'forge', 'DB_PASSWORD' => 'secret', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_DATABASE' => 'app',
    ]],
    'quoted value with a space' => ["DB_PASSWORD=\"ab c\"\n", ['DB_PASSWORD' => 'ab c']],
    'hash inside quotes' => ["DB_PASSWORD=\"ab#c\"\n", ['DB_PASSWORD' => 'ab#c']],
    'inline comment' => ["DB_PASSWORD=abc # note\n", ['DB_PASSWORD' => 'abc']],
    'escaped quote' => ['DB_PASSWORD="ab\"c"'."\n", ['DB_PASSWORD' => 'ab"c']],
    'newline escape in double quotes' => ['DB_PASSWORD="a\nb"'."\n", ['DB_PASSWORD' => "a\nb"]],
    'password ending in a double quote inside single quotes' => ["DB_PASSWORD='ab\"'\n", ['DB_PASSWORD' => 'ab"']],
    'password ending in a single quote inside double quotes' => ["DB_PASSWORD=\"ab'\"\n", ['DB_PASSWORD' => "ab'"]],
    'export prefix' => ["export DB_HOST=db.local\n", ['DB_HOST' => 'db.local']],
    'interpolation' => ["DB_HOST=db\nDB_DATABASE=\${DB_HOST}_app\n", ['DB_HOST' => 'db', 'DB_DATABASE' => 'db_app']],
    'fake key inside a multiline quoted value' => ["DB_HOST=real\nNOTE=\"first\nDB_HOST=fake\"\n", ['DB_HOST' => 'real']],
    'commented-out key then real key' => ["# DB_USERNAME=old\nDB_USERNAME=new\n", ['DB_USERNAME' => 'new']],
    'duplicate key, last wins' => ["DB_USERNAME=one\nDB_USERNAME=two\n", ['DB_USERNAME' => 'two']],
    'empty value' => ["DB_PASSWORD=\nDB_USERNAME=forge\n", ['DB_USERNAME' => 'forge', 'DB_PASSWORD' => '']],
    'CRLF file' => ["DB_USERNAME=forge\r\nDB_PASSWORD=secret\r\n", ['DB_USERNAME' => 'forge', 'DB_PASSWORD' => 'secret']],
    'no DB keys' => ["APP_ENV=production\nAPP_DEBUG=false\n", []],
    'empty file' => ['', []],
]);

test('it returns an empty array when the environment cannot be parsed', function () {
    expect(databaseFromEnv("DB_PASSWORD=\"unterminated\nDB_USERNAME=forge\n"))->toEqual([]);
});
