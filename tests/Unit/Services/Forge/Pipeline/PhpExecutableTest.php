<?php

use App\Actions\PhpExecutable;

test('it maps Forge php versions to the php executable', function (string $version, string $executable) {
    expect(PhpExecutable::run($version))->toBe($executable);
})->with([
    ['php85', 'php8.5'],
    ['php83', 'php8.3'],
    ['PHP 8.5', 'php8.5'],
    ['8.3', 'php8.3'],
]);

test('it falls back to php when the version has no digits to map', function () {
    expect(PhpExecutable::run(''))->toBe('php');
});
