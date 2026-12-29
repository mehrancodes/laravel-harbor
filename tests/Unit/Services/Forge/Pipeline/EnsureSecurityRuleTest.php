<?php

use App\Services\Comments\CommentService;
use App\Services\Forge\Data\ForgeSecurityRuleData;
use App\Services\Forge\Pipeline\EnsureSecurityRule;
use App\Services\Forge\Pipeline\PutCommentOnPullRequest;
use App\Services\Git\Contracts\GitProvider;

function securityService(?string $password = 'preview-pass-1', ?string $username = null)
{
    return configureMockService(['server' => '9', 'authPassword' => $password, 'authUsername' => $username]);
}

test('it creates one security rule over the whole site and remembers the login', function () {
    $service = securityService();
    $service->client->shouldReceive('listSecurityRules')->once()->with('9', 1)->andReturn([]);
    $service->client->shouldReceive('createSecurityRule')->once()->with('9', 1, [
        'name' => 'Harbor preview login',
        'path' => null,
        'credentials' => [['username' => 'preview', 'password' => 'preview-pass-1']],
    ]);

    (new EnsureSecurityRule)($service, fn ($s) => $s);

    expect($service->securityLogin)->toBe(['username' => 'preview', 'password' => 'preview-pass-1']);
});

test('it uses AUTH_USERNAME when given', function () {
    $service = securityService('preview-pass-1', 'alice');
    $service->client->shouldReceive('listSecurityRules')->andReturn([]);
    $service->client->shouldReceive('createSecurityRule')->once()->withArgs(
        fn ($s, $i, $p) => $p['credentials'][0]['username'] === 'alice'
    );

    (new EnsureSecurityRule)($service, fn ($s) => $s);
});

test('a second run makes no rule and shows no login', function () {
    $service = securityService();
    $service->client->shouldReceive('listSecurityRules')->once()->andReturn([
        new ForgeSecurityRuleData(id: 5, name: 'Harbor preview login', path: null),
    ]);
    $service->client->shouldNotReceive('createSecurityRule');

    (new EnsureSecurityRule)($service, fn ($s) => $s);

    expect($service->securityLogin)->toBeNull();
});

test('it does nothing without a password', function () {
    $service = securityService(null);
    $service->client->shouldNotReceive('listSecurityRules');
    $service->client->shouldNotReceive('createSecurityRule');

    (new EnsureSecurityRule)($service, fn ($s) => $s);
});

test('the password is never printed', function () {
    $service = securityService();
    $service->client->shouldReceive('listSecurityRules')->andReturn([]);
    $service->client->shouldReceive('createSecurityRule')->once();

    ob_start();
    (new EnsureSecurityRule)($service, fn ($s) => $s);
    $out = ob_get_clean();

    expect($out)->not->toContain('preview-pass-1');
});

test('the pull request comment has a login row only for a new rule', function () {
    $service = securityService();
    $service->setting->gitCommentEnabled = true;
    $service->setting->gitIssueNumber = '1';
    $service->setting->dbCreationRequired = false;
    $service->setting->environmentUrl = 'https://a.test';
    $service->siteNewlyMade = true;
    $service->securityLogin = ['username' => 'preview', 'password' => 'preview-pass-1'];

    $git = Mockery::mock(GitProvider::class);
    $git->shouldReceive('comment')->once()->withArgs(
        fn ($n, $body) => str_contains($body, 'Site login') && str_contains($body, 'preview / preview-pass-1')
    );
    (new PutCommentOnPullRequest($git, new CommentService))($service, fn ($s) => $s);

    $service->securityLogin = null;
    $git2 = Mockery::mock(GitProvider::class);
    $git2->shouldReceive('comment')->once()->withArgs(fn ($n, $body) => ! str_contains($body, 'Site login'));
    (new PutCommentOnPullRequest($git2, new CommentService))($service, fn ($s) => $s);
});
