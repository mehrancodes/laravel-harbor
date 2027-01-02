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

namespace App\Services\Forge;

use App\Rules\BranchNameRegex;
use App\Rules\DBSeed;
use App\Services\Forge\Exceptions\ValidationException;
use App\Traits\Outputifier;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ForgeSetting
{
    use Outputifier;

    /**
     * Forge API authentication token.
     */
    public string $token;

    /**
     * Forge organization slug.
     */
    public string $organization;

    /**
     * Forge Identifier for the server.
     */
    public string $server;

    /**
     * Website's domain name. Leave empty (or set to "on-forge.com")
     * to use Forge's free on-forge.com domain.
     */
    public ?string $domain = null;

    /**
     * Website's aliases.
     */
    public ?string $aliases;

    /**
     * Git service provider (e.g., github, gitlab).
     */
    public string $gitProvider;

    /**
     * Git repository URL or name.
     */
    public string $repository;

    /**
     * The git API provider (e.g., github, gitlab).
     */
    public ?string $gitApiProvider;

    /**
     * Override Git API base URL.
     */
    public ?string $gitApiUrl;

    /**
     * The git repository URL to be used with "custom" service provider
     */
    public ?string $repositoryUrl;

    /**
     * Git branch name.
     */
    public string $branch;

    /**
     * Type of the project (e.g., Laravel, WordPress).
     */
    public string $projectType;

    /**
     * PHP version (e.g., 7.4, 8.0).
     */
    public ?string $phpVersion = null;

    /**
     * The directory to deploy the site to.
     */
    public ?string $directory = null;

    public ?string $rootDirectory = null;

    /**
     * Pattern for subdomains.
     */
    public ?string $subdomainPattern = null;

    /**
     * Template for Nginx configuration.
     */
    public ?string $nginxTemplate = null;

    /**
     * Key/value pairs for customizing the Nginx template.
     */
    public ?string $nginxVariables = null;

    /**
     * Deployment script content.
     */
    public ?string $deployScript = null;

    /**
     * Key/value pairs to be added to the environment file at runtime.
     */
    public ?string $envKeys = null;

    /**
     * Custom command to execute.
     */
    public ?string $command = null;

    /**
     * Set the Forge timeout.
     */
    public string|int $timeoutSeconds;

    /**
     * How many times a request is sent again after Forge answers 429 Too Many Requests.
     */
    public string|int $rateLimitRetries = 3;

    /**
     * Flag to enable Quick Deploy.
     */
    public bool $quickDeploy;

    /**
     * Flag indicating if site isolation is needed.
     */
    public bool $siteIsolationRequired;

    /**
     * Username for the site isolation (default: formated branch name).
     */
    public ?string $siteIsolationUsername;

    /**
     * Flag indicating if a job scheduler is needed.
     */
    public bool $jobSchedulerRequired;

    /**
     * Flag indicating if a database should be created.
     */
    public bool $dbCreationRequired;

    /**
     * Flag indicating if Harbor should remove the existing old database.
     */
    public bool $forceDeleteOldDatabase;

    /**
     * The name of the database to be created
     */
    public ?string $dbName;

    /**
     * Flag / seeder class to seed the database after first provision.
     */
    public bool|string $dbSeed = false;

    /**
     * Path of a SQL file on the server, or an https:// URL the server downloads, to import into the database.
     */
    public ?string $dbImportSql = null;

    /**
     * Flag to keep values already set in an existing site's .env instead of overwriting them.
     */
    public bool $envKeepExisting = false;

    /**
     * Flag to import the SQL file on every deployment, not only first provision.
     */
    public bool $dbImportOnDeployment = false;

    /**
     * Flag to auto-source environment variables in deployment.
     */
    public bool $autoSourceRequired;

    /**
     * Flag to enable SSL certification.
     */
    public bool $sslRequired;

    /**
     * Flag to pause until site deployment completes during provisioning.
     */
    public bool $waitOnDeploy;

    /**
     * Flag to pause until SSL setup completes during provisioning.
     */
    public bool $waitOnSsl;

    /**
     * Git token.
     */
    public ?string $gitToken;

    /**
     * Git Issue number.
     */
    public ?string $gitIssueNumber;

    /**
     * Enable git comment on pull requests.
     */
    public bool $gitCommentEnabled;

    /**
     * Gets used to set the site subdomain manually.
     */
    public ?string $subdomainName;

    /**
     * Gets used to set the site domain manually.
     */
    public ?string $environmentUrl;

    /**
     * Is the Slack integration enabled?
     */
    public bool $slackAnnouncementEnabled;

    /**
     * The OAuth Token for the Slack Bot
     */
    public ?string $slackBotUserOauthToken;

    /**
     * Which channel to announce to on Slack
     */
    public ?string $slackChannel;

    /**
     * Enable support for Inertia SSR
     */
    public bool $inertiaSsrEnabled;

    /**
     * Enable deploy key creation and registration on the Git provider.
     */
    public bool $deployKey;

    /**
     * Optional manually provided public deploy key.
     */
    public ?string $deployKeyPublic;

    /**
     * Optional manually provided private deploy key.
     */
    public ?string $deployKeyPrivate;

    /**
     * The webhook URL to be added to the Forge site
     */
    public ?string $webhookUrl;

    /**
     * The queue workers to create on new site installation
     */
    public ?string $queueWorkers;

    /**
     * The daemons to create on new site installation
     */
    public ?string $daemons;

    /**
     * Password of the security rule over the whole site. No rule when empty.
     */
    public ?string $authPassword = null;

    /**
     * Username of the security rule (default: "preview").
     */
    public ?string $authUsername = null;

    public function __construct()
    {
        $this->init(config('forge'));
    }

    private function init(array $configurations): void
    {
        if (array_key_exists('db_seed', $configurations)) {
            $configurations['db_seed'] = self::normalizeDbSeed($configurations['db_seed']);
        }

        // A blank value means the default. Cast to a number it would be 0, which turns the retry off.
        if (blank($configurations['rate_limit_retries'] ?? null)) {
            unset($configurations['rate_limit_retries']);
        }

        // Warn only when the deprecated env var is explicitly set and the new one is not.
        if (getenv('FORGE_GITHUB_DEPLOY_KEY') !== false && getenv('FORGE_DEPLOY_KEY') === false) {
            $this->warning('---> FORGE_GITHUB_DEPLOY_KEY is deprecated. Please switch to FORGE_DEPLOY_KEY.');
        }

        $validator = $this->validate($configurations);

        if ($validator->fails()) {
            throw new ValidationException($validator->errors()->all());
        }

        // If validation passes, set properties
        foreach ($configurations as $key => $value) {
            if (property_exists($this, $key = Str::camel($key))) {
                $this->$key = $value;
            }
        }
    }

    /**
     * Env values arrive as strings: "false" and "0" must not seed, and "1" must not become a seeder class.
     */
    public static function normalizeDbSeed(mixed $value): bool|string
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value !== 0;
        }

        $value = trim((string) $value);

        if (in_array(strtolower($value), ['', '0', 'false', 'no', 'off', 'null'], true)) {
            return false;
        }

        if (in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }

        return $value;
    }

    protected function validate(array $configurations): \Illuminate\Validation\Validator
    {
        return Validator::make($configurations, [
            'token' => ['required'],
            'organization' => ['required', 'string'],
            'server' => ['required'],
            'domain' => ['nullable', 'string'],
            'aliases' => ['nullable', 'string'],
            'git_provider' => ['required', 'in:github,gitlab,gitlab-custom,bitbucket,custom'],
            'git_api_provider' => ['nullable', 'in:github,gitlab,gitlab-custom'],
            'git_api_url' => ['nullable', 'url'],
            'repository' => ['required'],
            'repository_url' => ['nullable', 'string', 'required_if:git_provider,custom'],
            'branch' => ['required', new BranchNameRegex],
            'project_type' => ['string'],
            'php_version' => ['nullable', 'string'],
            'directory' => ['nullable', 'string'],
            'root_directory' => ['nullable', 'string', 'regex:/^\S+$/'],
            'subdomain_pattern' => ['nullable', 'string'],
            'command' => ['nullable', 'string'],
            'nginx_template' => ['nullable', 'int'],
            'quick_deploy' => ['boolean'],
            'site_isolation_required' => ['boolean'],
            'site_isolation_username' => ['nullable', 'string'],
            'job_scheduler_required' => ['boolean'],
            'db_creation_required' => ['boolean'],
            'force_delete_old_database' => ['boolean'],
            'db_name' => ['nullable', 'string'],
            'db_seed' => [new DBSeed],
            'db_import_sql' => ['nullable', 'string'],
            'db_import_on_deployment' => ['boolean'],
            'env_keep_existing' => ['boolean'],
            'auto_source_required' => ['boolean'],
            'ssl_required' => ['boolean'],
            'wait_on_ssl' => ['boolean'],
            'wait_on_deploy' => ['boolean'],
            'timeout_seconds' => ['required', 'int', 'min:0'],
            'rate_limit_retries' => ['integer', 'min:0'],
            'git_comment_enabled' => ['required', 'boolean'],
            'git_issue_number' => ['exclude_if:git_comment_enabled,false', 'required', 'string'],
            'git_token' => ['exclude_if:git_comment_enabled,false', 'required', 'string'],
            'subdomain_name' => ['nullable', 'string', 'regex:/^[a-zA-Z0-9-_]+$/'],
            'environment_url' => ['nullable', 'url'],
            'webhook_url' => ['nullable', 'url'],
            'slack_announcement_enabled' => ['required', 'boolean'],
            'slack_bot_user_oauth_token' => ['exclude_if:slack_announcement_enabled,false', 'required', 'string'],
            'slack_channel' => ['exclude_if:slack_announcement_enabled,false', 'required', 'string'],
            'inertia_ssr_enabled' => ['required', 'boolean'],
            'deploy_key' => ['required', 'boolean'],
            'deploy_key_public' => ['nullable', 'string', 'required_with:deploy_key_private'],
            'deploy_key_private' => ['nullable', 'string', 'required_with:deploy_key_public'],
            'queue_workers' => ['nullable', 'string'],
            'daemons' => ['nullable', 'string'],
            'auth_password' => ['nullable', 'string', 'required_with:auth_username', 'regex:/^\S+$/'],
            'auth_username' => ['nullable', 'string'],
        ], [
            'auth_password.required_with' => 'AUTH_PASSWORD is required when AUTH_USERNAME is set.',
            'auth_password.regex' => 'AUTH_PASSWORD must not contain spaces; Forge refuses it.',
            'organization.required' => 'Forge Organization ID is required for Harbor v2. Please add it to your Harbor workflow configuration, or use Harbor v1. See: http://laravel-harbor.com/docs/upgrade-to-v2',
        ]);
    }
}
