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

use App\Traits\Outputifier;
use Dotenv\Dotenv;
use Dotenv\Exception\InvalidFileException;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;

class MergeEnvironmentVariables
{
    use AsAction;
    use Outputifier;

    public function handle(string $source, array $newVariables): string
    {
        $variables = [];

        foreach ($newVariables as $key => $value) {
            $variables[$this->normalizeKey((string) $key)] = $value;
        }

        $output = $this->merge($source, $variables);

        $this->guardAgainstBreakingTheFile($source, $output, $variables);

        return $output;
    }

    protected function merge(string $source, array $variables): string
    {
        $output = '';
        $matched = [];

        if (! empty($source)) {
            $output = $this->searchReplaceExistingVariables($source, $variables, $matched);
        }

        foreach (array_diff_key($variables, $matched) as $newKey => $newValue) {
            $output .= "$newKey=$newValue\n";
        }

        return $output;
    }

    /**
     * Never hand Forge a file Laravel can no longer read when the old one was fine.
     *
     * A value the user chose to write (for example one with an unquoted space) is
     * their call. So the merge is repeated with harmless values: if that still
     * breaks the file, the merge itself did it.
     */
    protected function guardAgainstBreakingTheFile(string $source, string $output, array $variables): void
    {
        if (! $this->parses($source) || $this->parses($output)) {
            return;
        }

        if ($this->parses($this->merge($source, array_map(fn () => 'x', $variables)))) {
            return;
        }

        throw new RuntimeException(
            'Merging the environment variables would produce a .env file that Laravel cannot parse, so it was not saved. '
            .'This is a Harbor bug: please report it with the shape of your .env file.'
        );
    }

    protected function parses(string $content): bool
    {
        try {
            Dotenv::parse($content);

            return true;
        } catch (InvalidFileException) {
            return false;
        }
    }

    protected function searchReplaceExistingVariables(string $source, array $newVariables, array &$matched): string
    {
        // A .env file is always separated by new lines. A semicolon is part of the line.
        $lines = preg_split('/\r?\n/', $source);

        // The newline that ends the file is not a line of its own. Counting it
        // would add one more blank line every time the merge runs again.
        if (count($lines) > 1 && end($lines) === '') {
            array_pop($lines);
        }
        $output = '';

        for ($i = 0; $i < count($lines); $i++) {
            $line = $lines[$i];
            $trimmed = trim($line);

            // Empty and whitespace-only lines become empty lines
            if ($trimmed === '') {
                $output .= "\n";
                continue;
            }

            if (str_starts_with($trimmed, '#')) {
                $output .= "$line\n";
                continue;
            }

            // Skip lines that don't contain equals signs (invalid env format)
            if (! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = $this->normalizeKey($key);

            $end = $this->findEndOfEntry($lines, $i, ltrim($value));
            $entry = $end === null ? $line : implode("\n", array_slice($lines, $i, $end - $i + 1));

            if ($key === '') {
                $this->warning("No key found for the assigned value \"$value\" inside your environment variables! Make sure to remove it.");
                $i = $end ?? $i;
                continue;
            }

            if (array_key_exists($key, $newVariables)) {
                $output .= "$key={$newVariables[$key]}\n";
                $matched[$key] = true;
            } elseif ($end === null) {
                // The quote is never closed, so keep the rest of the file as it is
                return $output.implode("\n", array_slice($lines, $i))."\n";
            } else {
                $output .= "$entry\n";
            }

            $i = $end ?? $i;
        }

        return $output;
    }

    /**
     * Find the last line of the entry starting at the given line.
     * Returns null when the value opens a quote which is never closed properly.
     */
    protected function findEndOfEntry(array $lines, int $start, string $value): ?int
    {
        if (! str_starts_with($value, '"') && ! str_starts_with($value, "'")) {
            return $start;
        }

        $pattern = $value[0] === '"' ? '/^"(?:[^"\\\\]++|\\\\.)*+"/s' : '/^\'[^\']*+\'/';

        for ($end = $start; $end < count($lines); $end++) {
            if ($end > $start) {
                $value .= "\n".$lines[$end];
            }

            if (preg_match($pattern, $value, $match)) {
                // Only whitespace or a comment may follow the closing quote
                $rest = ltrim(substr($value, strlen($match[0])));

                return $rest === '' || str_starts_with($rest, '#') ? $end : null;
            }
        }

        return null;
    }

    protected function normalizeKey(string $key): string
    {
        return preg_replace('/^export\s+/', '', trim($key));
    }
}
