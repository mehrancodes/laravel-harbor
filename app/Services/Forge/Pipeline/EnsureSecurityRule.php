<?php

declare(strict_types=1);

namespace App\Services\Forge\Pipeline;

use App\Services\Forge\ForgeService;
use App\Traits\Outputifier;
use Closure;

class EnsureSecurityRule
{
    use Outputifier;

    public const RULE_NAME = 'Harbor preview login';

    public const DEFAULT_USERNAME = 'preview';

    public function __invoke(ForgeService $service, Closure $next)
    {
        $password = $service->setting->authPassword ?? null;

        if ($password !== null && $password !== '') {
            $this->ensureRule($service, $password);
        }

        return $next($service);
    }

    private function ensureRule(ForgeService $service, string $password): void
    {
        foreach ($service->securityRules() as $rule) {
            if ($rule->name === self::RULE_NAME) {
                $this->information('Security rule is already in place.');

                return;
            }
        }

        $username = ($service->setting->authUsername ?? null) ?: self::DEFAULT_USERNAME;

        $this->information('Creating a security rule over the whole site.');
        $service->createSecurityRule([
            'name' => self::RULE_NAME,
            'path' => null,
            'credentials' => [['username' => $username, 'password' => $password]],
        ]);

        $service->securityLogin = ['username' => $username, 'password' => $password];
    }
}
