<?php

namespace AlignEx\Laravel;

use AlignEx\Laravel\Console\RetryPendingResultsCommand;
use AlignEx\Laravel\Services\AlignExClient;
use AlignEx\Laravel\Services\ResultEventInbox;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;

class AlignExServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/alignex.php', 'alignex');

        $this->app->singleton(AlignExClient::class, function ($app): AlignExClient {
            $config = $app['config']->get('alignex');

            return new AlignExClient(
                $app->make(Factory::class),
                (string) ($config['base_url'] ?? ''),
                (string) ($config['client_token'] ?? ''),
                (int) ($config['timeout'] ?? 10),
                (int) ($config['connect_timeout'] ?? 3),
            );
        });

        $this->app->singleton(ResultEventInbox::class, function ($app): ResultEventInbox {
            $config = $app['config']->get('alignex');

            return new ResultEventInbox(
                (string) ($config['webhook_secret'] ?? ''),
                (string) ($config['tenant_key'] ?? 'default'),
                (int) ($config['webhook_tolerance_seconds'] ?? 300),
                (int) ($config['result_processing_lease_seconds'] ?? 300),
                (int) ($config['webhook_max_bytes'] ?? 1048576),
            );
        });
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/admin.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'alignex');

        $this->publishes([
            __DIR__.'/../config/alignex.php' => config_path('alignex.php'),
        ], 'alignex-config');

        $this->publishes([
            __DIR__.'/../database/migrations/2026_12_24_000001_create_alignex_assessment_tables.php'
                => database_path('migrations/2026_12_24_000001_create_alignex_assessment_tables.php'),
            __DIR__.'/../database/migrations/2026_12_24_000002_create_alignex_result_events_table.php'
                => database_path('migrations/2026_12_24_000002_create_alignex_result_events_table.php'),
            __DIR__.'/../database/migrations/2026_12_24_000003_add_alignex_publication_request_payload.php'
                => database_path('migrations/2026_12_24_000003_add_alignex_publication_request_payload.php'),
        ], 'alignex-migrations');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/alignex'),
        ], 'alignex-views');

        if ($this->app->runningInConsole()) {
            $this->commands([RetryPendingResultsCommand::class]);
        }
    }
}
