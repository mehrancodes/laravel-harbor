<?php

declare(strict_types=1);

/**
 * This file is part of Laravel Harbor.
 *
 * (c) Mehran Rasulian <mehran.rasulian@gmail.com>
 *
 *  For the full copyright and license information, please view the LICENSE
 *  file that was distributed with this source code.
 */

namespace App\Actions;

use Lorisleiva\Actions\Concerns\AsAction;

class TextToArray
{
    use AsAction;

    /**
     * Matches, in order of preference: a comment line, an assignment with a
     * quoted value (which may contain ";" and new lines), or any other segment.
     */
    private const SEGMENT_PATTERN = '/
        ^[ \t]*+\#[^\n]*+
        |
        [^=;\n]*+ = [ \t]*+
        (?: "(?:[^"\\\\]++|\\\\.)*+" | \'[^\']*+\' )
        (?= (?:[ \t]++\#[^;\n]*+)? [ \t\r]*+ (?:;|$) )
        (?:[ \t]++\#[^;\n]*+)?
        |
        [^;\n]++
    /msx';

    public function handle(?string $content): ?array
    {
        if (empty($content)) {
            return [];
        }

        preg_match_all(self::SEGMENT_PATTERN, $content, $matches);

        $output = [];
        foreach ($matches[0] as $variable) {
            if (str_starts_with(ltrim($variable), '#')) {
                continue;
            }

            $var = explode('=', $variable, 2);

            $key = trim($var[0]);
            $value = rtrim($var[1] ?? '', "\r");

            if ($key === '' || $value === '') {
                continue;
            }

            $output[$key] = $value;
        }

        return $output;
    }
}
