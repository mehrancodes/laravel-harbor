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

use App\Services\Forge\ForgeService;
use App\Traits\Outputifier;
use Closure;

class ImportDatabaseFromSql
{
    use Outputifier;

    public function __invoke(ForgeService $service, Closure $next)
    {
        if (! ($file = $service->setting->dbImportSql)) {
            return $next($service);
        }

        if (! $service->siteNewlyMade && ! $service->setting->dbImportOnDeployment) {
            return $next($service);
        }

        return $this->attemptImport($service, $next, $file);
    }

    public function attemptImport(ForgeService $service, Closure $next, string $file)
    {
        $this->information(sprintf('Importing database from %s.', $file));

        if (empty($service->database['DB_USERNAME']) || empty($service->database['DB_PASSWORD'])) {
            $service->setDatabase($service->databaseFromSiteEnvironment());
        }

        if (empty($service->database['DB_USERNAME']) || empty($service->database['DB_PASSWORD'])) {
            $this->warning('---> Database import skipped: no DB_USERNAME or DB_PASSWORD found. Continuing the deploy.');

            return $next($service);
        }

        if ($service->siteNewlyMade && ! $this->databaseUserIsReady($service)) {
            $this->warning('---> Database import skipped: the new database user could not connect in time. Continuing the deploy.');

            return $next($service);
        }

        $content = $this->buildImportCommandContent($service, $file);

        $siteCommand = $service->waitForSiteCommand(
            $service->client->runSiteCommandAndFind(
                $service->setting->server,
                $service->site->id,
                $content
            )
        );

        if ($siteCommand->status === 'failed') {
            $this->warning(sprintf('---> Database import failed with message: %s. Continuing the deploy.', $siteCommand->output));

            return $next($service);
        }

        if ($siteCommand->status !== 'finished') {
            $this->warning('---> Database import did not finish in time. Continuing the deploy.');

            return $next($service);
        }

        return $next($service);
    }

    /**
     * Forge creates the database user in the background, so it may not exist yet right after a new site is made.
     */
    protected function databaseUserIsReady(ForgeService $service): bool
    {
        $siteCommand = $service->waitForSiteCommand(
            $service->client->runSiteCommandAndFind(
                $service->setting->server,
                $service->site->id,
                $this->buildReadinessCommandContent($service)
            )
        );

        return $siteCommand->status === 'finished';
    }

    /**
     * One command that retries on the server for about 60 seconds. The subshell keeps "exit" away from Forge's own script.
     */
    public function buildReadinessCommandContent(ForgeService $service): string
    {
        $flag = str_contains($service->server->databaseType ?? '', 'postgres') ? '-c' : '-e';

        return sprintf(
            '(for i in $(seq 1 20); do %s %s "SELECT 1" > /dev/null && echo "Database user ready after $i attempt(s)." && exit 0; sleep 3; done; exit 1)',
            $this->buildDatabaseConnection($service),
            $flag
        );
    }

    public function buildImportCommandContent(ForgeService $service, string $file): string
    {
        $extract = match (pathinfo($file, PATHINFO_EXTENSION)) {
            'gz' => 'gunzip < '.escapeshellarg($file),
            'zip' => 'unzip -p '.escapeshellarg($file),
            default => 'cat '.escapeshellarg($file),
        };

        // Without pipefail a missing or corrupt dump goes unnoticed: the database client gets no input and exits 0.
        return implode(' ', [
            'set -o pipefail;',
            $extract,
            '|',
            $this->buildDatabaseConnection($service),
        ]);
    }

    protected function buildDatabaseConnection(ForgeService $service): string
    {
        $databaseType = $service->server->databaseType ?? '';

        if (str_contains($databaseType, 'postgres')) {
            // A URI without a host is read as "user:password" = "host:port", so the host and port are always given.
            // ON_ERROR_STOP makes psql exit non-zero on a bad statement instead of skipping it.
            return sprintf(
                'psql %s -v ON_ERROR_STOP=1',
                escapeshellarg(sprintf(
                    'postgres://%s:%s@%s:%s/%s',
                    rawurlencode((string) $service->database['DB_USERNAME']),
                    rawurlencode((string) $service->database['DB_PASSWORD']),
                    $service->database['DB_HOST'] ?? '127.0.0.1',
                    $service->database['DB_PORT'] ?? '5432',
                    $service->getFormattedDatabaseName(),
                )),
            );
        }

        return implode(' ', array_filter([
            str_contains($databaseType, 'mariadb') ? 'mariadb' : 'mysql',
            '-u '.escapeshellarg((string) $service->database['DB_USERNAME']),
            '-p'.escapeshellarg((string) $service->database['DB_PASSWORD']),
            isset($service->database['DB_HOST']) ? '-h '.escapeshellarg((string) $service->database['DB_HOST']) : null,
            isset($service->database['DB_PORT']) ? '-P '.escapeshellarg((string) $service->database['DB_PORT']) : null,
            escapeshellarg($service->getFormattedDatabaseName()),
        ]));
    }
}
