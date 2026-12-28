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

class PhpExecutable
{
    use AsAction;

    /**
     * Forge's phpVersion strings don't exactly map to the executable.
     * For example php83 corresponds to the php8.3 executable.
     * This workaround assumes no minor versions above 9!
     */
    public function handle(?string $phpVersion): string
    {
        // Forge sends the site's version as "php85" on some calls and as the label "PHP 8.5" on others.
        $digits = preg_replace('/\D/', '', (string) $phpVersion);

        if (strlen($digits) < 2) {
            return 'php';
        }

        return 'php'.substr($digits, 0, 1).'.'.substr($digits, 1);
    }
}
