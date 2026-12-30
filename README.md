[![Actions Status](https://github.com/mehrancodes/laravel-harbor/actions/workflows/run-tests.yml/badge.svg?event=pull_request)](https://github.com/mehrancodes/laravel-harbor/actions)

# Harbor for Laravel Forge
### On-demand preview environments for pull requests

## Table of Contents

- [Introduction](#introduction)
- [Project Status](#project-status)
- [Documentation](#documentation)
- [Requirements](#requirements)
- [License](#license)

## Introduction

Harbor is a CLI tool that creates a preview site on [Laravel Forge](https://forge.laravel.com) for each pull request, so you can test a change before you merge it. It sets up the site, database, scheduler and domain, and removes the site when you tear it down.

`"Don't merge until you preview"`

## Project Status

I'm no longer adding new features to Harbor. Building and testing them needs a Laravel Forge account, which I no longer keep for this project. Pull requests with new features are still very welcome.

## Documentation

Installation and usage are covered in the [documentation](https://laravel-harbor.com/docs/introduction/) at [laravel-harbor.com](https://laravel-harbor.com).

If a deployment fails, see [Troubleshooting Deployments](https://laravel-harbor.com/docs/troubleshooting-deployments/).

## Requirements

- A server on Laravel Forge.
- `FORGE_ORGANIZATION`: your Forge organization slug.
- A Forge API token with the [scopes Harbor needs](https://laravel-harbor.com/docs/configuration/#forge-organization).

For preview servers that run queues and Redis:

- Set swap to at least 8 GB.
- Keep Horizon process counts low.
- Set `maxmemory` for each Redis instance, and check that Redis and PHP workers fit in RAM.
- Use a separate Redis instance per role (cache, queue, sessions) when needed.
- Monitor memory use, evictions, out-of-memory events and queue lag.

## License

Harbor is open-source software licensed under the [MIT License](LICENSE).

Harbor is a community project. It is not affiliated with or endorsed by Laravel.
