<?php

use App\Services\Forge\Data\ForgeSiteCommandData;
use App\Services\Forge\Pipeline\ImportDatabaseFromSql;

test('it skips import when no SQL file is configured', function () {
    $service = configureMockService([
        'dbImportOnDeployment' => true,
        'dbImportSql' => null,
    ]);

    $next = fn () => true;
    $pipe = Mockery::mock(ImportDatabaseFromSql::class)
        ->makePartial();
    $pipe->shouldReceive('attemptImport')
        ->never();

    expect($pipe($service, $next))->toBe(true);
});

test('it skips import when site is not new and import on deployment is disabled', function () {
    $service = configureMockService([
        'dbImportOnDeployment' => false,
        'dbImportSql' => 'xyz.sql',
    ]);
    $service->siteNewlyMade = false;

    $next = fn () => true;
    $pipe = Mockery::mock(ImportDatabaseFromSql::class)
        ->makePartial();
    $pipe->shouldReceive('attemptImport')
        ->never();

    expect($pipe($service, $next))->toBe(true);
});

test('it attempts import when siteNewlyMade is false, dbImportOnDeployment is true, and file is present', function () {
    $service = configureMockService([
        'dbImportOnDeployment' => true,
        'dbImportSql' => 'xyz.sql',
    ]);

    $next = fn () => true;
    $pipe = Mockery::mock(ImportDatabaseFromSql::class)
        ->makePartial();
    $pipe->shouldReceive('attemptImport')
        ->once()
        ->andReturn($next());

    expect($pipe($service, $next))->toBe(true);
});

test('it attempts import when siteNewlyMade is true and file is present', function () {
    $service = configureMockService([
        'dbImportOnDeployment' => false,
        'dbImportSql' => 'xyz.sql',
    ]);
    $service->siteNewlyMade = true;

    $next = fn () => true;
    $pipe = Mockery::mock(ImportDatabaseFromSql::class)
        ->makePartial();
    $pipe->shouldReceive('attemptImport')
        ->once()
        ->andReturn($next());

    expect($pipe($service, $next))->toBe(true);
});

test('it generates import command', function (string $databaseType, string $file, string $expected) {
    $service = configureMockService(
        settings: [
            'dbName' => 'my_db',
        ],
        serverAttributes: [
            'databaseType' => $databaseType,
        ]
    );
    $service->setDatabase([
        'DB_USERNAME' => 'foo',
        'DB_PASSWORD' => 'bar',
        'DB_HOST' => '1.2.3.4',
        'DB_PORT' => 1234,
    ]);

    $pipe = new ImportDatabaseFromSql;

    expect($pipe->buildImportCommandContent($service, '/path/to/'.$file))
        ->toBe($expected);
})->with([
    'mysql with .gz extension' => ['mysql', 'db.sql.gz', "set -o pipefail; gunzip < '/path/to/db.sql.gz' | mysql -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],
    'mysql with .zip extension' => ['mysql', 'db.sql.zip', "set -o pipefail; unzip -p '/path/to/db.sql.zip' | mysql -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],
    'mysql with .sql extension' => ['mysql', 'db.sql', "set -o pipefail; cat '/path/to/db.sql' | mysql -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],

    'mariadb with .gz extension' => ['mariadb', 'db.sql.gz', "set -o pipefail; gunzip < '/path/to/db.sql.gz' | mariadb -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],
    'mariadb with .zip extension' => ['mariadb', 'db.sql.zip', "set -o pipefail; unzip -p '/path/to/db.sql.zip' | mariadb -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],
    'mariadb with .sql extension' => ['mariadb', 'db.sql', "set -o pipefail; cat '/path/to/db.sql' | mariadb -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],

    'postgres with .gz extension' => ['postgres', 'db.sql.gz', "set -o pipefail; gunzip < '/path/to/db.sql.gz' | psql 'postgres://foo:bar@1.2.3.4:1234/my_db' -v ON_ERROR_STOP=1"],
    'postgres with .zip extension' => ['postgres', 'db.sql.zip', "set -o pipefail; unzip -p '/path/to/db.sql.zip' | psql 'postgres://foo:bar@1.2.3.4:1234/my_db' -v ON_ERROR_STOP=1"],
    'postgres with .sql extension' => ['postgres', 'db.sql', "set -o pipefail; cat '/path/to/db.sql' | psql 'postgres://foo:bar@1.2.3.4:1234/my_db' -v ON_ERROR_STOP=1"],
]);

test('it executes import command with finished response', function () {
    $service = configureMockService(
        settings: [
            'dbName' => 'my_db',
            'server' => 1,
        ],
        siteAttributes: [
            'id' => 2,
        ],
        serverAttributes: [
            'databaseType' => 'mysql',
        ]
    );
    $service->setDatabase([
        'DB_USERNAME' => 'foo',
        'DB_PASSWORD' => 'bar',
        'DB_HOST' => '1.2.3.4',
        'DB_PORT' => 1234,
    ]);

    $siteCommand = new ForgeSiteCommandData(
        id: 10,
        serverId: 1,
        siteId: 2,
        command: "set -o pipefail; cat 'x.sql' | mysql -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'",
        status: 'finished',
        output: '',
        exitCode: 0,
    );

    $service->client->shouldReceive('runSiteCommandAndFind')
        ->with(1, 2, "set -o pipefail; cat 'x.sql' | mysql -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'")
        ->once()
        ->andReturn($siteCommand);

    $service->shouldReceive('waitForSiteCommand')
        ->with($siteCommand)
        ->once()
        ->andReturn($siteCommand);

    $next = fn () => true;

    $pipe = new ImportDatabaseFromSql;
    $result = $pipe->attemptImport(
        $service,
        $next,
        'x.sql'
    );

    expect($result)->toBe(true);
});

test('it executes import command with failure status', function () {
    $service = configureMockService(
        settings: [
            'dbName' => 'my_db',
            'server' => 1,
        ],
        siteAttributes: [
            'id' => 2,
        ],
        serverAttributes: [
            'databaseType' => 'mysql',
        ]
    );
    $service->setDatabase([
        'DB_USERNAME' => 'foo',
        'DB_PASSWORD' => 'bar',
    ]);

    $siteCommand = new ForgeSiteCommandData(
        id: 10,
        serverId: 1,
        siteId: 2,
        command: 'import',
        status: 'failed',
        output: 'oops',
        exitCode: 1,
    );

    $service->client->shouldReceive('runSiteCommandAndFind')
        ->once()
        ->andReturn($siteCommand);

    $service->shouldReceive('waitForSiteCommand')
        ->with($siteCommand)
        ->once()
        ->andReturn($siteCommand);

    $next = fn () => true;

    $pipe = new ImportDatabaseFromSql;
    $result = $pipe->attemptImport(
        $service,
        $next,
        'x.sql'
    );

    expect($result)->toBeTrue();
});

test('it executes import command with missing status', function () {
    $service = configureMockService(
        settings: [
            'dbName' => 'my_db',
            'server' => 1,
        ],
        siteAttributes: [
            'id' => 2,
        ],
        serverAttributes: [
            'databaseType' => 'mysql',
        ]
    );
    $service->setDatabase([
        'DB_USERNAME' => 'foo',
        'DB_PASSWORD' => 'bar',
    ]);

    $siteCommand = new ForgeSiteCommandData(
        id: 10,
        serverId: 1,
        siteId: 2,
        command: 'import',
        status: null,
        output: null,
        exitCode: null,
    );

    $service->client->shouldReceive('runSiteCommandAndFind')
        ->once()
        ->andReturn($siteCommand);

    $service->shouldReceive('waitForSiteCommand')
        ->with($siteCommand)
        ->once()
        ->andReturn($siteCommand);

    $next = fn () => true;

    $pipe = new ImportDatabaseFromSql;
    $result = $pipe->attemptImport(
        $service,
        $next,
        'x.sql'
    );

    expect($result)->toBeTrue();
});

test('it loads database credentials from the site environment when none were set', function () {
    $service = configureMockService(
        settings: ['dbName' => 'my_db', 'server' => 1],
        siteAttributes: ['id' => 2],
        serverAttributes: ['databaseType' => 'mysql'],
    );
    $service->shouldReceive('siteEnvironmentFile')
        ->once()
        ->andReturn("APP_KEY=abc\nDB_USERNAME=app\nDB_PASSWORD=\"s3cret\"\nDB_HOST=127.0.0.1\nDB_PORT=3306\n");

    $siteCommand = new ForgeSiteCommandData(
        id: 10, serverId: 1, siteId: 2, command: 'import', status: 'finished', output: null, exitCode: 0,
    );

    $service->client->shouldReceive('runSiteCommandAndFind')
        ->once()
        ->withArgs(fn ($server, $site, $content) => str_contains($content, "-u 'app' -p's3cret' -h '127.0.0.1' -P '3306'"))
        ->andReturn($siteCommand);

    $service->shouldReceive('waitForSiteCommand')
        ->with($siteCommand)
        ->once()
        ->andReturn($siteCommand);

    $next = fn () => 'next';

    expect((new ImportDatabaseFromSql)->attemptImport($service, $next, 'x.sql'))->toBe('next');
});

test('it continues without running the command when no database credentials exist', function () {
    $service = configureMockService(
        settings: ['dbName' => 'my_db', 'server' => 1],
        siteAttributes: ['id' => 2],
        serverAttributes: ['databaseType' => 'mysql'],
    );
    $service->shouldReceive('siteEnvironmentFile')
        ->once()
        ->andReturn("APP_KEY=abc\n");

    $service->client->shouldReceive('runSiteCommandAndFind')->never();

    $called = false;
    $next = function () use (&$called) {
        $called = true;

        return 'next';
    };

    expect((new ImportDatabaseFromSql)->attemptImport($service, $next, 'x.sql'))->toBe('next');
    expect($called)->toBeTrue();
});

test('it generates a readiness command that retries as the new database user', function (string $databaseType, string $expected) {
    $service = configureMockService(['dbName' => 'my_db'], [], ['databaseType' => $databaseType]);
    $service->setDatabase(['DB_USERNAME' => 'foo', 'DB_PASSWORD' => 'bar', 'DB_HOST' => '1.2.3.4', 'DB_PORT' => 1234]);

    expect((new ImportDatabaseFromSql)->buildReadinessCommandContent($service))
        ->toContain('seq 1 20', 'sleep 3', $expected);
})->with([
    'mysql' => ['mysql84', "mysql -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db' -e \"SELECT 1\""],
    'postgres' => ['postgres16', "psql 'postgres://foo:bar@1.2.3.4:1234/my_db' -v ON_ERROR_STOP=1 -c \"SELECT 1\""],
]);

test('it imports on a new site only once the database user is ready', function (string $readiness, array $expectedCommands) {
    $service = configureMockService(['dbName' => 'my_db', 'server' => 1], ['id' => 2], ['databaseType' => 'mysql']);
    $service->siteNewlyMade = true;
    $service->setDatabase(['DB_USERNAME' => 'foo', 'DB_PASSWORD' => 'bar']);

    $commands = [];
    $service->client->shouldReceive('runSiteCommandAndFind')->andReturnUsing(
        function ($server, $site, $content) use (&$commands, $readiness) {
            $isCheck = str_contains($content, 'SELECT 1');
            $commands[] = $isCheck ? 'check' : 'import';

            return new ForgeSiteCommandData(
                id: 10, serverId: 1, siteId: 2, command: $content, status: $isCheck ? $readiness : 'finished', output: '', exitCode: 0,
            );
        }
    );

    expect((new ImportDatabaseFromSql)->attemptImport($service, fn () => 'next', 'x.sql'))->toBe('next');
    expect($commands)->toBe($expectedCommands);
})->with([
    'ready' => ['finished', ['check', 'import']],
    'never ready' => ['failed', ['check']],
]);

test('it fills in the local Postgres host and port and encodes the credentials', function () {
    $service = configureMockService(['dbName' => 'my_db'], [], ['databaseType' => 'postgres18']);
    $service->setDatabase(['DB_USERNAME' => 'pr_x', 'DB_PASSWORD' => 'p@ss/w:rd']);

    expect((new ImportDatabaseFromSql)->buildImportCommandContent($service, '/d.sql'))
        ->toBe("set -o pipefail; cat '/d.sql' | psql 'postgres://pr_x:p%40ss%2Fw%3Ard@127.0.0.1:5432/my_db' -v ON_ERROR_STOP=1");
});

test('it quotes the dump path and credentials for the shell', function () {
    $service = configureMockService(['dbName' => 'my_db'], [], ['databaseType' => 'mysql84']);
    $service->setDatabase(['DB_USERNAME' => 'app', 'DB_PASSWORD' => "p\$a`ss w'd"]);

    expect((new ImportDatabaseFromSql)->buildImportCommandContent($service, '/home/forge/my dump.sql'))
        ->toBe("set -o pipefail; cat '/home/forge/my dump.sql' | mysql -u 'app' -p'p\$a`ss w'\\''d' 'my_db'");
});
