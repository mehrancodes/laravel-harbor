<?php

use App\Services\Forge\Data\ForgeSiteCommandData;
use App\Services\Forge\Exceptions\ProvisioningException;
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
    'mysql with .gz extension' => ['mysql', 'db.sql.gz', "set -o pipefail 2>/dev/null || true; test -r '/path/to/db.sql.gz' || exit 1; gunzip < '/path/to/db.sql.gz' | mysql -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],
    'mysql with .zip extension' => ['mysql', 'db.sql.zip', "set -o pipefail 2>/dev/null || true; test -r '/path/to/db.sql.zip' || exit 1; unzip -p '/path/to/db.sql.zip' | mysql -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],
    'mysql with .sql extension' => ['mysql', 'db.sql', "set -o pipefail 2>/dev/null || true; test -r '/path/to/db.sql' || exit 1; cat '/path/to/db.sql' | mysql -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],

    'mariadb with .gz extension' => ['mariadb', 'db.sql.gz', "set -o pipefail 2>/dev/null || true; test -r '/path/to/db.sql.gz' || exit 1; gunzip < '/path/to/db.sql.gz' | mariadb -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],
    'mariadb with .zip extension' => ['mariadb', 'db.sql.zip', "set -o pipefail 2>/dev/null || true; test -r '/path/to/db.sql.zip' || exit 1; unzip -p '/path/to/db.sql.zip' | mariadb -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],
    'mariadb with .sql extension' => ['mariadb', 'db.sql', "set -o pipefail 2>/dev/null || true; test -r '/path/to/db.sql' || exit 1; cat '/path/to/db.sql' | mariadb -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'"],

    'postgres with .gz extension' => ['postgres', 'db.sql.gz', "set -o pipefail 2>/dev/null || true; test -r '/path/to/db.sql.gz' || exit 1; gunzip < '/path/to/db.sql.gz' | psql 'postgres://foo:bar@1.2.3.4:1234/my_db'"],
    'postgres with .zip extension' => ['postgres', 'db.sql.zip', "set -o pipefail 2>/dev/null || true; test -r '/path/to/db.sql.zip' || exit 1; unzip -p '/path/to/db.sql.zip' | psql 'postgres://foo:bar@1.2.3.4:1234/my_db'"],
    'postgres with .sql extension' => ['postgres', 'db.sql', "set -o pipefail 2>/dev/null || true; test -r '/path/to/db.sql' || exit 1; cat '/path/to/db.sql' | psql 'postgres://foo:bar@1.2.3.4:1234/my_db'"],
]);

test('it defaults postgres host and port when they are not configured', function () {
    $service = configureMockService(
        settings: [
            'dbName' => 'my_db',
        ],
        serverAttributes: [
            'databaseType' => 'postgres17',
        ]
    );
    $service->setDatabase([
        'DB_USERNAME' => 'foo',
        'DB_PASSWORD' => 'bar',
    ]);

    $pipe = new ImportDatabaseFromSql;

    expect($pipe->buildImportCommandContent($service, 'db.sql'))
        ->toBe("set -o pipefail 2>/dev/null || true; test -r 'db.sql' || exit 1; cat 'db.sql' | psql 'postgres://foo:bar@127.0.0.1:5432/my_db'");
});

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

    $expectedCommand = "set -o pipefail 2>/dev/null || true; test -r 'x.sql' || exit 1; cat 'x.sql' | mysql -u 'foo' -p'bar' -h '1.2.3.4' -P '1234' 'my_db'";

    $siteCommand = new ForgeSiteCommandData(
        id: 10,
        serverId: 1,
        siteId: 2,
        command: $expectedCommand,
        status: 'finished',
        output: '',
        exitCode: 0,
    );

    $service->client->shouldReceive('runSiteCommand')
        ->with(1, 2, $expectedCommand)
        ->once()
        ->andReturn($siteCommand);

    $service->shouldReceive('waitForSiteCommand')
        ->with($siteCommand)
        ->once()
        ->andReturn($siteCommand);

    $next = fn () => true;

    $pipe = new ImportDatabaseFromSql;
    $result = $pipe->attemptImport($service, $next, 'x.sql');

    expect($result)->toBe(true);
});

test('it fails import command with failure status', function () {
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

    $service->client->shouldReceive('runSiteCommand')->once()->andReturn($siteCommand);
    $service->shouldReceive('waitForSiteCommand')->with($siteCommand)->once()->andReturn($siteCommand);

    $pipe = new ImportDatabaseFromSql;

    expect(fn () => $pipe->attemptImport($service, fn () => true, 'x.sql'))
        ->toThrow(ProvisioningException::class, '---> Database import failed with message: oops');
});

test('it fails import when command finishes with a non-zero exit code', function () {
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
        status: 'finished',
        output: 'bad',
        exitCode: 1,
    );

    $service->client->shouldReceive('runSiteCommand')->once()->andReturn($siteCommand);
    $service->shouldReceive('waitForSiteCommand')->with($siteCommand)->once()->andReturn($siteCommand);

    $pipe = new ImportDatabaseFromSql;

    expect(fn () => $pipe->attemptImport($service, fn () => true, 'x.sql'))
        ->toThrow(ProvisioningException::class, '---> Database import failed with message: bad');
});

test('it fails import when command does not finish', function () {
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

    $service->client->shouldReceive('runSiteCommand')->once()->andReturn($siteCommand);
    $service->shouldReceive('waitForSiteCommand')->with($siteCommand)->once()->andReturn($siteCommand);

    $pipe = new ImportDatabaseFromSql;

    expect(fn () => $pipe->attemptImport($service, fn () => true, 'x.sql'))
        ->toThrow(ProvisioningException::class, '---> Database import did not finish (status: unknown).');
});

test('it reads database credentials from the site environment when missing', function () {
    $service = configureMockService(
        settings: [
            'dbName' => 'pr162_c1',
            'server' => 1,
            'dbImportOnDeployment' => true,
            'dbImportSql' => '.harbor/dumps/probe.sql',
        ],
        siteAttributes: [
            'id' => 2,
        ],
        serverAttributes: [
            'databaseType' => 'mysql84',
        ]
    );
    $service->siteNewlyMade = false;

    $service->client->shouldReceive('getSiteEnvironment')
        ->with(1, 2)
        ->once()
        ->andReturn("DB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=pr162_c1\nDB_USERNAME=pr162_c1\nDB_PASSWORD=secret\n");

    $expectedCommand = "set -o pipefail 2>/dev/null || true; test -r '.harbor/dumps/probe.sql' || exit 1; cat '.harbor/dumps/probe.sql' | mysql -u 'pr162_c1' -p'secret' -h '127.0.0.1' -P '3306' 'pr162_c1'";
    $siteCommand = new ForgeSiteCommandData(
        id: 10,
        serverId: 1,
        siteId: 2,
        command: $expectedCommand,
        status: 'finished',
        output: '',
        exitCode: 0,
    );

    $service->client->shouldReceive('runSiteCommand')
        ->with(1, 2, $expectedCommand)
        ->once()
        ->andReturn($siteCommand);

    $service->shouldReceive('waitForSiteCommand')
        ->with($siteCommand)
        ->once()
        ->andReturn($siteCommand);

    $pipe = new ImportDatabaseFromSql;

    expect($pipe->attemptImport($service, fn () => true, '.harbor/dumps/probe.sql'))->toBe(true);
    expect($service->database['DB_USERNAME'])->toBe('pr162_c1');
    expect($service->database['DB_PASSWORD'])->toBe('secret');
});

test('it fails import when database credentials cannot be resolved', function () {
    $service = configureMockService(
        settings: [
            'dbName' => 'pr162_c1',
            'server' => 1,
            'dbImportOnDeployment' => true,
            'dbImportSql' => '.harbor/dumps/probe.sql',
        ],
        siteAttributes: [
            'id' => 2,
        ],
        serverAttributes: [
            'databaseType' => 'mysql84',
        ]
    );
    $service->siteNewlyMade = false;

    $service->client->shouldReceive('getSiteEnvironment')
        ->with(1, 2)
        ->once()
        ->andReturn("APP_ENV=production\n");

    $pipe = new ImportDatabaseFromSql;

    expect(fn () => $pipe->attemptImport($service, fn () => true, '.harbor/dumps/probe.sql'))
        ->toThrow(ProvisioningException::class, '---> Unable to determine database credentials for import.');
});
