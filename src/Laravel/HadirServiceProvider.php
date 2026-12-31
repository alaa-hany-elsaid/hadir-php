<?php

declare(strict_types=1);

namespace HadirChat\Laravel;

use HadirChat\HadirClient;
use HadirChat\Laravel\Http\VerifyHadirWebhook;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Laravel: `HADIR_KEY` (and `HADIR_SECRET` for a signed key; leave it empty for
 * an automation key) in .env, then inject HadirClient or use the `Hadir` facade.
 * Webhooks: `Route::hadirWebhook('/hadir/webhook', HandleHadirEvent::class)`, or the
 * `hadir.webhook` middleware on your own route, with `HADIR_WEBHOOK_SECRET`.
 * `php artisan vendor:publish --tag=hadir-config` copies config/hadir.php.
 */
final class HadirServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/hadir.php', 'hadir');
        $this->app->singleton(HadirClient::class, fn ($app) => new HadirClient(
            (string) $app['config']->get('hadir.key'),
            ((string) $app['config']->get('hadir.secret')) ?: null,
            ['base_url' => (string) $app['config']->get('hadir.base_url'), 'max_retries' => (int) $app['config']->get('hadir.max_retries')],
        ));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/config/hadir.php' => config_path('hadir.php')], 'hadir-config');
        $this->app->make(Router::class)->aliasMiddleware('hadir.webhook', VerifyHadirWebhook::class);
        // Route::hadirWebhook('/hadir/webhook', HandleHadirEvent::class): a POST route behind the signature check.
        if (! Route::hasMacro('hadirWebhook')) {
            Route::macro('hadirWebhook', fn (string $uri, mixed $action) => Route::post($uri, $action)->middleware(VerifyHadirWebhook::class));
        }
    }
}
