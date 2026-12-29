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

namespace App\Commands;

use App\Services\Forge\ForgeService;
use App\Services\Forge\Pipeline\AnnounceSiteOnSlack;
use App\Services\Forge\Pipeline\CreateDaemons;
use App\Services\Forge\Pipeline\CreateDatabase;
use App\Services\Forge\Pipeline\CreateQueueWorkers;
use App\Services\Forge\Pipeline\CreateWebhook;
use App\Services\Forge\Pipeline\DeploySite;
use App\Services\Forge\Pipeline\EnableInertiaSupport;
use App\Services\Forge\Pipeline\EnsureJobScheduled;
use App\Services\Forge\Pipeline\EnsureSecurityRule;
use App\Services\Forge\Pipeline\FindServer;
use App\Services\Forge\Pipeline\FindSite;
use App\Services\Forge\Pipeline\ImportDatabaseFromSql;
use App\Services\Forge\Pipeline\NginxTemplateSearchReplace;
use App\Services\Forge\Pipeline\ObtainLetsEncryptCertification;
use App\Services\Forge\Pipeline\OrCreateNewSite;
use App\Services\Forge\Pipeline\PrepareDeployKey;
use App\Services\Forge\Pipeline\PutCommentOnPullRequest;
use App\Services\Forge\Pipeline\RunOptionalCommands;
use App\Services\Forge\Pipeline\SeedDatabase;
use App\Services\Forge\Pipeline\UpdateDeployScript;
use App\Services\Forge\Pipeline\UpdateEnvironmentVariables;
use App\Traits\Outputifier;
use Illuminate\Support\Facades\Pipeline;
use LaravelZero\Framework\Commands\Command;

class ProvisionCommand extends Command
{
    use Outputifier;

    protected $signature = 'provision';

    protected $description = 'Deploys the preview environment on a new site.';

    public function handle(ForgeService $service): int
    {
        Pipeline::send($service)
            ->through([
                FindServer::class,
                FindSite::class,
                PrepareDeployKey::class,
                OrCreateNewSite::class,
                NginxTemplateSearchReplace::class,
                CreateDatabase::class,
                ObtainLetsEncryptCertification::class,
                UpdateEnvironmentVariables::class,
                UpdateDeployScript::class,
                ImportDatabaseFromSql::class,
                DeploySite::class,
                SeedDatabase::class,
                CreateWebhook::class,
                RunOptionalCommands::class,
                EnsureJobScheduled::class,
                EnsureSecurityRule::class,
                CreateDaemons::class,
                CreateQueueWorkers::class,
                PutCommentOnPullRequest::class,
                AnnounceSiteOnSlack::class,
                EnableInertiaSupport::class,
            ])
            ->then(function () use ($service) {
                if ($service->deploymentFinished === false) {
                    $this->failCommand('Provisioning failed: the deployment did not succeed. Site Link: '.$service->getSiteLink());

                    return;
                }

                $this->success('Provisioning complete! Your environment is now set up and ready to use.');
                $this->success('Site Link: '.$service->getSiteLink());
            });

        return $service->deploymentFinished === false ? self::FAILURE : self::SUCCESS;
    }
}
