<?php

use App\Actions\MergeEnvironmentVariables;

it('it can merge custom variables with source environment variables securely', function ($actual, $expected) {
    expect(
        MergeEnvironmentVariables::run(
            $actual['source'],
            $actual['content']
        )
    )
        ->toBe($expected);
})
    ->with([
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n\nAPP_KEY=\nAPP_ENV=local\n",
                'content' => [
                    'GOOGLE_API' => 'MY_API_KEY',
                    'APP_KEY' => 'APP_KEY_VALUE',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\nAPP_KEY=APP_KEY_VALUE\nAPP_ENV=local\n\nGOOGLE_API=MY_API_KEY\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n\nPUSHER_APP_ID=\n\nAPP_ENV=local\n",
                'content' => [
                    'GOOGLE_API' => 'MY_API_KEY',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\nPUSHER_APP_ID=\n\nAPP_ENV=local\n\nGOOGLE_API=MY_API_KEY\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n\n\n",
                'content' => [
                    'GOOGLE_API' => 'MY_API_KEY',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\n\n\nGOOGLE_API=MY_API_KEY\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n\n",
                'content' => [
                    'APP_NAME' => 'Project Name',
                ],
            ],
            'expected' => "APP_NAME=Project Name\n\n\n",
        ],
        [
            'actual' => [
                'source' => "=Laravel\n\n",
                'content' => [
                    'APP_KEY' => 'APP_KEY_VALUE',
                ],
            ],
            'expected' => "\n\nAPP_KEY=APP_KEY_VALUE\n",
        ],
        [
            'actual' => [
                'source' => '',
                'content' => [
                    'APP_NAME' => 'Project Name',
                ],
            ],
            'expected' => "APP_NAME=Project Name\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n# Here be dragons\nAPP_ENV=local\n",
                'content' => [],
            ],
            'expected' => "APP_NAME=Laravel\n# Here be dragons\nAPP_ENV=local\n\n",
        ],
        // Test cases for GitHub issue #127 - handling empty lines and malformed entries
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n \n\t\nAPP_ENV=local\n",
                'content' => [
                    'APP_ENV' => 'staging',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\n\nAPP_ENV=staging\n\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\nJUST_TEXT_NO_EQUALS\nAPP_ENV=local\n",
                'content' => [
                    'APP_ENV' => 'staging',
                ],
            ],
            'expected' => "APP_NAME=Laravel\nAPP_ENV=staging\n\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n\n\n\nAPP_ENV=local\n",
                'content' => [
                    'NEW_VAR' => 'new_value',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\n\n\nAPP_ENV=local\n\nNEW_VAR=new_value\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n   \n\t\t\n  \t  \nAPP_ENV=local\n",
                'content' => [
                    'APP_ENV' => 'production',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\n\n\nAPP_ENV=production\n\n",
        ],
    ]);

it('keeps semicolons, comments and multiline values intact', function (string $source, array $variables, string $expected) {
    expect(MergeEnvironmentVariables::run($source, $variables))->toBe($expected);
})
    ->with([
        'semicolons' => [
            "A=1\n# note; B=2\nC=a;b;c",
            ['A' => '2'],
            "A=2\n# note; B=2\nC=a;b;c\n",
        ],
        'untouched multiline value' => [
            "KEY=\"line one\n\n# not a comment\nsay \\\"hi\\\"\"\nB='x\ny'",
            [],
            "KEY=\"line one\n\n# not a comment\nsay \\\"hi\\\"\"\nB='x\ny'\n",
        ],
        'overridden multiline value' => [
            "KEY=\"one\ntwo\"\nB=1",
            ['KEY' => 'new'],
            "KEY=new\nB=1\n",
        ],
        'hash, export, spaces and repeated keys' => [
            "X=\"a#b\"\nexport Y=1\nZ = 1 # note\nX=old",
            ['X' => '2', 'Y' => '2', 'Z' => '2'],
            "X=2\nY=2\nZ=2\nX=2\n",
        ],
        'unclosed quote' => [
            "A=\"open\nrest\nB=1",
            [],
            "A=\"open\nrest\nB=1\n",
        ],
        'windows line endings' => [
            "A=1\r\nB=2",
            ['B' => '3'],
            "A=1\nB=3\n",
        ],
    ]);
