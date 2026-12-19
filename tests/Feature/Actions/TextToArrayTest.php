<?php

use App\Actions\TextToArray;

it('it converts key/value strings to array by semicolon and new-line', function ($actual, $expected) {
    expect(
        TextToArray::run(
            $actual['content'],
        )
    )
        ->toBe($expected);
})
    ->with([
        [
            'actual' => [
                'content' => 'GOOGLE_API=MY_API_KEY;APP_KEY=ba=)(*&^%$#@!se64:psYUiUHUTds+8TLxgsUqAw=',
            ],
            'expected' => [
                'GOOGLE_API' => 'MY_API_KEY',
                'APP_KEY' => 'ba=)(*&^%$#@!se64:psYUiUHUTds+8TLxgsUqAw=',
            ],
        ],
        [
            'actual' => [
                'content' => "GOOGLE_API=MY_API_KEY\nGITHUB_API=MY_SECOND_KEY",
            ],
            'expected' => [
                'GOOGLE_API' => 'MY_API_KEY',
                'GITHUB_API' => 'MY_SECOND_KEY',
            ],
        ],
        [
            'actual' => [
                'content' => "GOOGLE_API=MY_API_KEY\nINVALID_COMMENT INVALID_VALUE\nGITHUB_API=MY_SECOND_KEY",
            ],
            'expected' => [
                'GOOGLE_API' => 'MY_API_KEY',
                'GITHUB_API' => 'MY_SECOND_KEY',
            ],
        ],
        [
            'actual' => [
                'content' => "GOOGLE_API=MY_API_KEY\n\nGITHUB_API=MY_SECOND_KEY",
            ],
            'expected' => [
                'GOOGLE_API' => 'MY_API_KEY',
                'GITHUB_API' => 'MY_SECOND_KEY',
            ],
        ],
        [
            'actual' => [
                'content' => "APP_NAME=Laravel\nAPP_ENV=production\nAPP_KEY=\n\nLOG_LEVEL=debug",
            ],
            'expected' => [
                'APP_NAME' => 'Laravel',
                'APP_ENV' => 'production',
                'LOG_LEVEL' => 'debug',
            ],
        ],
        [
            'actual' => [
                'content' => '',
            ],
            'expected' => [],
        ],
    ]);

it('handles zero values, spacing, comments and quoted values', function (string $content, array $expected) {
    expect(TextToArray::run($content))->toBe($expected);
})
    ->with([
        'zero' => ['APP_DEBUG=0', ['APP_DEBUG' => '0']],
        'spaces after semicolons' => ['A=1; B=2;', ['A' => '1', 'B' => '2']],
        'windows line endings' => ["A=1\r\nB=2\r\n", ['A' => '1', 'B' => '2']],
        'comments' => ["# OLD=1; OTHER=2\nA=1; # B=2", ['A' => '1']],
        'quoted values' => [
            "A=\"x;y\";B='one\ntwo'\nC=\"3\"",
            ['A' => '"x;y"', 'B' => "'one\ntwo'", 'C' => '"3"'],
        ],
    ]);
