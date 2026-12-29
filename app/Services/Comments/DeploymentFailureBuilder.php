<?php

declare(strict_types=1);

namespace App\Services\Comments;

class DeploymentFailureBuilder implements CommentInterface
{
    public function getName(): string
    {
        return 'Deployment';
    }

    public function getType(): string
    {
        return 'text';
    }

    public function getContent(): string
    {
        return 'Deployment failed or did not finish in time. The site may be broken, see the Harbor run for details.';
    }
}
