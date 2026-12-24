<?php

namespace AlignEx\Laravel;

use AlignEx\Laravel\Services\AlignExClient;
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
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/alignex.php' => config_path('alignex.php'),
        ], 'alignex-config');

        $this->publishes([
            __DIR__.'/../database/migrations/2026_12_24_000001_create_alignex_assessment_tables.php'
                => database_path('migrations/2026_12_24_000001_create_alignex_assessment_tables.php'),
        ], 'alignex-migrations');
    }
}
