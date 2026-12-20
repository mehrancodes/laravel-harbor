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
            'expected' => "APP_NAME=Laravel\n\nAPP_KEY=APP_KEY_VALUE\nAPP_ENV=local\nGOOGLE_API=MY_API_KEY\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n\nPUSHER_APP_ID=\n\nAPP_ENV=local\n",
                'content' => [
                    'GOOGLE_API' => 'MY_API_KEY',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\nPUSHER_APP_ID=\n\nAPP_ENV=local\nGOOGLE_API=MY_API_KEY\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n\n\n",
                'content' => [
                    'GOOGLE_API' => 'MY_API_KEY',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\n\nGOOGLE_API=MY_API_KEY\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n\n",
                'content' => [
                    'APP_NAME' => 'Project Name',
                ],
            ],
            'expected' => "APP_NAME=Project Name\n\n",
        ],
        [
            'actual' => [
                'source' => "=Laravel\n\n",
                'content' => [
                    'APP_KEY' => 'APP_KEY_VALUE',
                ],
            ],
            'expected' => "\nAPP_KEY=APP_KEY_VALUE\n",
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
            'expected' => "APP_NAME=Laravel\n# Here be dragons\nAPP_ENV=local\n",
        ],
        // Test cases for GitHub issue #127 - handling empty lines and malformed entries
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n \n\t\nAPP_ENV=local\n",
                'content' => [
                    'APP_ENV' => 'staging',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\n\nAPP_ENV=staging\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\nJUST_TEXT_NO_EQUALS\nAPP_ENV=local\n",
                'content' => [
                    'APP_ENV' => 'staging',
                ],
            ],
            'expected' => "APP_NAME=Laravel\nAPP_ENV=staging\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n\n\n\nAPP_ENV=local\n",
                'content' => [
                    'NEW_VAR' => 'new_value',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\n\n\nAPP_ENV=local\nNEW_VAR=new_value\n",
        ],
        [
            'actual' => [
                'source' => "APP_NAME=Laravel\n   \n\t\t\n  \t  \nAPP_ENV=local\n",
                'content' => [
                    'APP_ENV' => 'production',
                ],
            ],
            'expected' => "APP_NAME=Laravel\n\n\n\nAPP_ENV=production\n",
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

it('does not add blank lines when it runs again on its own output', function (string $source) {
    $once = MergeEnvironmentVariables::run($source, ['APP_ENV' => 'staging']);
    $output = $once;

    foreach (range(1, 5) as $ignored) {
        $output = MergeEnvironmentVariables::run($output, ['APP_ENV' => 'staging']);
    }

    expect($output)->toBe($once);
})->with([
    'plain' => ["A=1\nB=2\n"],
    'blank line in the middle' => ["A=1\n\nB=2\n"],
    'no trailing newline' => ["A=1\nAPP_ENV=local"],
    'multiline value' => ["A=\"x\ny\"\nAPP_ENV=local\n"],
]);

it('refuses to return a file Laravel can no longer read', function () {
    $broken = new class extends MergeEnvironmentVariables
    {
        protected function merge(string $source, array $variables): string
        {
            return "A=1\nB=\"x\" junk\n";
        }
    };

    $broken->handle("A=1\nB=2\n", ['B' => '3']);
})->throws(RuntimeException::class, 'cannot parse');

it('leaves an unquoted value with a space to the user', function () {
    expect(MergeEnvironmentVariables::run("A=1\n", ['APP_NAME' => 'My App']))->toBe("A=1\nAPP_NAME=My App\n");
});

it('does not block a file that was already unreadable', function () {
    expect(MergeEnvironmentVariables::run("A=\"open\nB=1\n", ['B' => '2']))->toBe("A=\"open\nB=1\nB=2\n");
});
