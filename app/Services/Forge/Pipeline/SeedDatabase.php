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

namespace App\Services\Forge\Pipeline;

use App\Services\Forge\Exceptions\ProvisioningException;
use App\Services\Forge\ForgeService;
use App\Traits\Outputifier;
use Closure;

class SeedDatabase
{
    use Outputifier;

    public function __invoke(ForgeService $service, Closure $next)
    {
        if (! $this->normalizeDbSeed($service->setting->dbSeed)) {
            return $next($service);
        }

        if (! $service->siteNewlyMade) {
            return $next($service);
        }

        return $this->attemptSeed($service, $next);
    }

    public function attemptSeed(ForgeService $service, Closure $next)
    {
        $this->information('Seeding database.');

        $content = $this->buildSeedCommandContent($service);

        $siteCommand = $service->waitForSiteCommand(
            $service->client->runSiteCommand(
                $service->setting->server,
                $service->site->id,
                $content
            )
        );

        if ($this->commandFailed($siteCommand)) {
            throw new ProvisioningException(sprintf(
                '---> Database seed failed with message: %s',
                filled($siteCommand->output) ? $siteCommand->output : 'Unknown error'
            ));
        }

        if ($siteCommand->status !== 'finished') {
            throw new ProvisioningException(sprintf(
                '---> Database seed did not finish (status: %s).',
                $siteCommand->status ?? 'unknown'
            ));
        }

        return $next($service);
    }

    protected function commandFailed($siteCommand): bool
    {
        if ($siteCommand->status === 'failed') {
            return true;
        }

        return $siteCommand->status === 'finished'
            && $siteCommand->exitCode !== null
            && $siteCommand->exitCode !== 0;
    }

    public function buildSeedCommandContent(ForgeService $service): string
    {
        $seed = $this->normalizeDbSeed($service->setting->dbSeed);

        $parts = [
            $this->phpExecutable($service->site->phpVersion ?? $service->setting->phpVersion),
            'artisan',
            'db:seed',
            '--force',
            '--no-interaction',
        ];

        if (is_string($seed)) {
            $parts[] = '--class='.escapeshellarg($seed);
        }

        return implode(' ', $parts);
    }

    protected function normalizeDbSeed(mixed $value): bool|string
    {
        if (is_bool($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return false;
        }

        $normalized = strtolower(trim($value));

        if (in_array($normalized, ['', '0', 'false', 'no', 'off'], true)) {
            return false;
        }

        if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }

        return trim($value);
    }

    protected function phpExecutable(?string $phpVersion): string
    {
        $value = strtolower(trim((string) $phpVersion));

        if ($value === '') {
            return 'php';
        }

        if (str_starts_with($value, 'php')) {
            $value = trim(substr($value, 3));
        }

        if (preg_match('/^(\d+)\.(\d+)/', $value, $matches)) {
            return sprintf('php%s.%s', $matches[1], $matches[2]);
        }

        if (preg_match('/^(\d)(\d)$/', $value, $matches)) {
            return sprintf('php%s.%s', $matches[1], $matches[2]);
        }

        if (preg_match('/^(\d+)$/', $value, $matches)) {
            return 'php'.$matches[1];
        }

        return 'php';
    }
}
