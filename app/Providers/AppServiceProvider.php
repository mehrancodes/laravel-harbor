<?php

namespace App\Providers;

use App\Services\Forge\Api\ForgeClient;
use App\Services\Forge\Api\ForgeConnector;
use App\Services\Forge\Api\SaloonForgeClient;
use App\Services\Forge\Api\Support\CursorPaginator;
use App\Services\Forge\ForgeService;
use App\Services\Forge\ForgeSetting;
use App\Services\Git\Contracts\GitProvider;
use App\Services\Git\GitProviderFactory;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        //
    }

    public function register(): void
    {
        $this->app->singleton(ForgeSetting::class, fn () => new ForgeSetting());
        $this->app->singleton(GitProvider::class, fn () => GitProviderFactory::make(app(ForgeSetting::class)));

        $this->app->singleton(ForgeClient::class, function () {
            $setting = app(ForgeSetting::class);

            return new SaloonForgeClient(
                connector: new ForgeConnector($setting->token, (int) $setting->timeoutSeconds),
                paginator: new CursorPaginator(),
                organization: $setting->organization,
                rateLimitRetries: (int) $setting->rateLimitRetries,
            );
        });

        $this->app->singleton(ForgeService::class, function () {
            return new ForgeService(
                app(ForgeSetting::class),
                app(ForgeClient::class)
            );
        });
    }
}
