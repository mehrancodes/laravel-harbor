<?php

declare(strict_types=1);

namespace App\Actions\Forge;

use App\Actions\MergeEnvironmentVariables;
use App\Actions\TextToArray;
use App\Services\Forge\ForgeService;
use App\Traits\Outputifier;
use Dotenv\Dotenv;
use Dotenv\Exception\InvalidFileException;

class UpdateForgeEnvironmentVariables
{
    use Outputifier;

    /**
     * Handle the update of environment variables in a Forge site.
     *
     * @param ForgeService $service
     * @return bool
     */
    public function handle(ForgeService $service): bool
    {
        $newKeys = array_merge(
            TextToArray::run($service->setting->envKeys),
            $service->database
        );

        if ($service->setting->sslRequired || $service->usesOnForgeDomain()) {
            $newKeys = array_merge($newKeys, ['APP_URL' => $service->getSiteLink()]);
        }

        if (empty($newKeys)) {
            return false;
        }

        $source = $service->siteEnvironmentFile();

        if ($service->setting->envKeepExisting && ! $service->siteNewlyMade) {
            $newKeys = $this->withoutExistingValues($newKeys, $source);

            if (empty($newKeys)) {
                return false;
            }
        }

        $mergedEnvs = MergeEnvironmentVariables::run($source, $newKeys);

        $service->updateSiteEnvironmentFile($mergedEnvs);

        return true;
    }

    /**
     * Drop the keys that already have a value in the site's .env. A key that is
     * missing, commented out or empty (for example "STRIPE_KEY=" from .env.example)
     * is still added.
     */
    protected function withoutExistingValues(array $newKeys, string $source): array
    {
        try {
            $existing = Dotenv::parse($source);
        } catch (InvalidFileException) {
            return $newKeys;
        }

        $kept = array_filter(
            array_keys($newKeys),
            fn ($key) => isset($existing[$key]) && $existing[$key] !== ''
        );

        if ($kept !== []) {
            $this->information('Keeping existing environment variables: '.implode(', ', $kept));
        }

        return array_diff_key($newKeys, array_flip($kept));
    }
}
