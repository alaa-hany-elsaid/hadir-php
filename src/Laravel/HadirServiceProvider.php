<?php

declare(strict_types=1);

namespace HadirChat\Laravel;

use HadirChat\HadirClient;
use Illuminate\Support\ServiceProvider;

/**
 * Laravel: `HADIR_KEY` and `HADIR_SECRET` in .env, then inject HadirClient or
 * use the `Hadir` facade. `php artisan vendor:publish --tag=hadir-config`
 * copies config/hadir.php if you want to change the base URL or retries.
 */
final class HadirServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/hadir.php', 'hadir');
        $this->app->singleton(HadirClient::class, fn ($app) => new HadirClient(
            (string) $app['config']->get('hadir.key'),
            (string) $app['config']->get('hadir.secret'),
            ['base_url' => (string) $app['config']->get('hadir.base_url'), 'max_retries' => (int) $app['config']->get('hadir.max_retries')],
        ));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/config/hadir.php' => config_path('hadir.php')], 'hadir-config');
    }
}
