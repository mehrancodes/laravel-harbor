<?php

return [
    // Forge API authentication token.
    'token' => env('FORGE_TOKEN'),

    // Forge organization slug.
    'organization' => env('FORGE_ORGANIZATION'),

    // Forge Identifier for the server.
    'server' => env('FORGE_SERVER'),

    // Website's domain name. Leave empty (or set to "on-forge.com") to use
    // Forge's free on-forge.com domain, e.g. https://<branch>.on-forge.com.
    // on-forge.com names are global across all Forge users, so Harbor always adds a
    // stable suffix: <name>-<hash>, e.g. https://pr-42-1a2b3c.on-forge.com.
    'domain' => env('FORGE_DOMAIN'),

    // Website's aliases
    'aliases' => env('FORGE_ALIASES'),

    // Git service provider used by Forge to clone the repository.
    // One of: github, gitlab, gitlab-custom, bitbucket, custom.
    'git_provider' => env('FORGE_GIT_PROVIDER', 'github'),

    // API provider Harbor uses for deploy keys and comments.
    // Defaults to git_provider when omitted.
    'git_api_provider' => env('FORGE_GIT_API_PROVIDER'),

    // Optional API base URL, useful for self-hosted GitHub/GitLab.
    'git_api_url' => env('GIT_API_URL'),

    // Git repository name.
    'repository' => env('FORGE_GIT_REPOSITORY'),

    // Git repository URL, used when git_provider is 'custom'
    'repository_url' => env('FORGE_GIT_REPOSITORY_URL'),

    // Git branch name.
    'branch' => env('FORGE_GIT_BRANCH'),

    // Creates and registers a deploy key for the site.
    // FORGE_GITHUB_DEPLOY_KEY is deprecated but still supported.
    'deploy_key' => env('FORGE_DEPLOY_KEY', env('FORGE_GITHUB_DEPLOY_KEY', false)),

    // Optional BYO deploy key pair for custom/self-hosted setups.
    'deploy_key_public' => env('FORGE_DEPLOY_KEY_PUBLIC'),
    'deploy_key_private' => env('FORGE_DEPLOY_KEY_PRIVATE'),

    // Pattern for subdomains.
    'subdomain_pattern' => env('FORGE_SUBDOMAIN_PATTERN'),

    // Deployment script content.
    'deploy_script' => env('FORGE_DEPLOY_SCRIPT'),

    // Template for Nginx configuration.
    'nginx_template' => env('FORGE_NGINX_TEMPLATE'),

    // Keep values already set in the site's .env when an existing site is provisioned again. Only keys that are
    // missing or empty are added from FORGE_ENV_KEYS. A new site always gets all of them (default: false).
    'env_keep_existing' => env('FORGE_ENV_KEEP_EXISTING', false),

    // Key/value pairs for customizing the Nginx template.
    'nginx_variables' => env('FORGE_NGINX_VARIABLES'),

    // Key/value pairs to be added to the environment file at runtime.
    'env_keys' => env('FORGE_ENV_KEYS'),

    // PHP version (default: 'php82').
    'php_version' => env('FORGE_PHP_VERSION'),

    // Type of the project (default: 'php').
    'project_type' => env('FORGE_PROJECT_TYPE', 'php'),

    // The directory to deploy the site to (default: '/public').
    'directory' => env('FORGE_DIRECTORY', '/public'),

    'root_directory' => env('FORGE_ROOT_DIRECTORY'),

    // Flag indicating if site isolation is needed (default: false).
    'site_isolation_required' => env('FORGE_SITE_ISOLATION', false),

    // Username for the site isolation (default: formated branch name).
    'site_isolation_username' => env('FORGE_SITE_ISOLATION_USERNAME', null),

    // Flag indicating if a job scheduler is needed (default: false).
    'job_scheduler_required' => env('FORGE_JOB_SCHEDULER', false),

    // Flag to auto-source environment variables in deployment (default: false).
    'auto_source_required' => env('FORGE_AUTO_SOURCE_REQUIRED', false),

    // Flag indicating if a database should be created (default: false).
    'db_creation_required' => env('FORGE_DB_CREATION_REQUIRED', false),

    // Flag indicating if Harbor should remove the existing old database (default: false).
    'force_delete_old_database' => env('FORCE_DELETE_OLD_DATABASE', false),

    // Flag to enable Quick Deploy (default: false).
    'quick_deploy' => env('FORGE_QUICK_DEPLOY', false),

    // Override default database and database username, if needed. Defaults to the site name.
    'db_name' => env('FORGE_DB_NAME', null),

    // Seed the database after first provision (default: false). Set to a class name for a custom seeder.
    'db_seed' => env('FORGE_DB_SEED', false),

    // Import the database via a SQL file on the server, or an https:// URL the server downloads (default: null). Supports .sql, .gz, and .zip.
    'db_import_sql' => env('FORGE_DB_IMPORT_SQL', null),

    // Flag to perform database import on every deployment, not only first provision (default: false).
    'db_import_on_deployment' => env('FORGE_DB_IMPORT_ON_DEPLOYMENT', false),

    // Flag to enable SSL certification (default: false).
    'ssl_required' => env('FORGE_SSL_REQUIRED', false),

    // Flag to pause until SSL setup completes during provisioning (default: true).
    'wait_on_ssl' => env('FORGE_WAIT_ON_SSL', true),

    // Flag to pause until site deployment completes during provisioning (default: true).
    'wait_on_deploy' => env('FORGE_WAIT_ON_DEPLOY', true),

    // Set the Forge timeout. (default: 180).
    'timeout_seconds' => env('FORGE_TIMEOUT_SECONDS', 180),

    // How many times to resend a request after Forge answers 429 Too Many Requests (default: 3, 0 = no retry).
    // Harbor waits for the Retry-After seconds Forge sends (60 if missing) before each retry.
    'rate_limit_retries' => env('FORGE_RATE_LIMIT_RETRIES', 3),

    // Set the git token.
    'git_token' => env('GIT_TOKEN'),

    // Enable provision site information comment on pull requests.
    'git_comment_enabled' => env('GIT_COMMENT_ENABLED', false),

    // Set the git issue number used for adding comments on pull requests.
    'git_issue_number' => env('GIT_ISSUE_NUMBER'),

    // Subdomain name used for the Forge site domain instead of branch name.
    'subdomain_name' => env('SUBDOMAIN_NAME'),

    // Environment URL used for the provision site information comment.
    'environment_url' => env('FORGE_ENVIRONMENT_URL'),

    // The token that will be used to send notifications a Slack channel.
    'slack_announcement_enabled' => env('SLACK_ANNOUNCEMENT_ENABLED', false),

    // The token that will be used to send notifications a Slack channel.
    'slack_bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),

    // The channel that will be used to send notifications about site provisioning
    'slack_channel' => env('SLACK_CHANNEL'),

    // Used to create a Forge daemon to start inertia ssr.
    'inertia_ssr_enabled' => env('INERTIA_SSR_ENABLED', false),

    // The webhook URL to be added to the Forge site.
    'webhook_url' => env('FORGE_WEBHOOK_URL'),

    // The queue workers to be added to Forge site
    'queue_workers' => env('FORGE_QUEUE_WORKERS'),

    // The daemons to create on a Forge server
    'daemons' => env('FORGE_DAEMONS'),

    // Password for one Forge security rule over the whole site. Leave empty for no rule.
    'auth_password' => env('AUTH_PASSWORD'),

    // Username for that rule (default: "preview"). Needs AUTH_PASSWORD.
    'auth_username' => env('AUTH_USERNAME'),
];
