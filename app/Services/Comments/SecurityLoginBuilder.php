<?php

declare(strict_types=1);

namespace App\Services\Comments;

class SecurityLoginBuilder implements CommentInterface
{
    public function __construct(public string $username, public string $password)
    {
    }

    public function getName(): string
    {
        return 'Site login';
    }

    public function getType(): string
    {
        return 'text';
    }

    public function getContent(): string
    {
        return sprintf('%s / %s', $this->username, $this->password);
    }
}
