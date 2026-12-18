<?php

use App\Rules\DBSeed;
use App\Services\Forge\ForgeSetting;

test('it normalizes env style db seed values', function (mixed $value, bool|string $expected) {
    expect(ForgeSetting::normalizeDbSeed($value))->toBe($expected);
})->with([
    'string false' => ['false', false],
    'string zero' => ['0', false],
    'empty string' => ['', false],
    'string true' => ['true', true],
    'string one' => ['1', true],
    'bool true' => [true, true],
    'bool false' => [false, false],
    'seeder class' => ['Database\\Seeders\\DemoSeeder', 'Database\\Seeders\\DemoSeeder'],
]);

test('db seed rule rejects values that are not a class name', function () {
    $errors = [];

    (new DBSeed)->validate('db_seed', '--class=x', function ($message) use (&$errors) {
        $errors[] = $message;
    });

    expect($errors)->toHaveCount(1);
});

test('db seed rule accepts a seeder class name', function () {
    $errors = [];

    (new DBSeed)->validate('db_seed', 'Database\\Seeders\\DemoSeeder', function ($message) use (&$errors) {
        $errors[] = $message;
    });

    expect($errors)->toBeEmpty();
});
