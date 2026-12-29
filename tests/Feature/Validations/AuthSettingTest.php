<?php

use App\Services\Forge\Exceptions\ValidationException;
use App\Services\Forge\ForgeSetting;

function forgeConfig(array $extra): void
{
    config()->set('forge', array_merge(config('forge'), [
        'token' => 't', 'organization' => 'o', 'server' => '1', 'git_provider' => 'github',
        'repository' => 'a/b', 'branch' => 'main', 'project_type' => 'php',
        'timeout_seconds' => 1, 'git_comment_enabled' => false, 'slack_announcement_enabled' => false,
        'inertia_ssr_enabled' => false, 'deploy_key' => false, 'subdomain_pattern' => null,
        'auth_password' => null, 'auth_username' => null,
    ], $extra));
}

test('a username without a password stops with an error naming AUTH_PASSWORD', function () {
    forgeConfig(['auth_username' => 'alice', 'auth_password' => null]);

    expect(fn () => new ForgeSetting)->toThrow(ValidationException::class, 'AUTH_PASSWORD');
});

test('a password with spaces is refused', function () {
    forgeConfig(['auth_password' => 'two words']);

    expect(fn () => new ForgeSetting)->toThrow(ValidationException::class, 'AUTH_PASSWORD');
});

test('a password alone is accepted', function () {
    forgeConfig(['auth_password' => 'preview-pass-1']);

    expect((new ForgeSetting)->authPassword)->toBe('preview-pass-1');
});
