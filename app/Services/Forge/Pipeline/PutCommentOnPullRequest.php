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

use App\Services\Comments\CommentService;
use App\Services\Forge\ForgeService;
use App\Services\Git\Contracts\GitProvider;
use App\Traits\Outputifier;
use Closure;

class PutCommentOnPullRequest
{
    use Outputifier;

    public function __construct(public GitProvider $gitProvider, public CommentService $commentService)
    {
    }

    public function __invoke(ForgeService $service, Closure $next)
    {
        if ($service->setting->gitCommentEnabled && $service->siteNewlyMade) {

            $this->information('Including the site information to the pull request.');

            $this->gitProvider->comment($service->setting->gitIssueNumber, $this->getTable($service));
        }

        return $next($service);
    }

    protected function getTable(ForgeService $service): string
    {
        $this->commentService->setEnvironmentUrl($service->getSiteLink());

        if ($service->setting->dbCreationRequired) {
            $this->commentService->setDatabase(
                $service->database['DB_DATABASE'],
                $service->database['DB_USERNAME'],
                $service->database['DB_PASSWORD'],
                $service->server->ipAddress,
            );
        }

        if ($service->deploymentFinished === false) {
            $this->commentService->setDeploymentFailure();
        }

        if ($service->securityLogin !== null) {
            $this->commentService->setSecurityLogin(
                $service->securityLogin['username'],
                $service->securityLogin['password'],
            );
        }

        return $this->commentService->toMarkdown();
    }
}
