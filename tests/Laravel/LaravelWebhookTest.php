<?php

declare(strict_types=1);

namespace HadirChat\Tests\Laravel;

use HadirChat\Laravel\HadirServiceProvider;
use HadirChat\Webhook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;

/** 0.2.0: the Laravel webhook route and middleware check the signature before the controller runs. */
final class LaravelWebhookTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [HadirServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('hadir.webhook_secret', 'whsec_test');
    }

    protected function defineRoutes($router): void
    {
        Route::hadirWebhook('/hadir/webhook', fn (Request $request) => response()->json(['got' => $request->attributes->get('hadir_event')['event'] ?? null]));
    }

    private function signed(string $body, string $secret = 'whsec_test'): array
    {
        $ts = (string) time();

        return ['HTTP_X-Hadir-Timestamp' => $ts, 'HTTP_X-Hadir-Signature' => 'sha256='.hash_hmac('sha256', "{$ts}.{$body}", $secret), 'CONTENT_TYPE' => 'application/json'];
    }

    public function test_a_signed_event_reaches_the_controller(): void
    {
        $body = '{"id":"evt_1","event":"order.created","data":{}}';
        $this->call('POST', '/hadir/webhook', [], [], [], $this->signed($body), $body)
            ->assertOk()->assertJson(['got' => 'order.created']);
    }

    public function test_a_wrong_signature_never_reaches_it(): void
    {
        $body = '{"id":"evt_1","event":"order.created","data":{}}';
        $this->call('POST', '/hadir/webhook', [], [], [], $this->signed($body, 'other'), $body)->assertStatus(401);
        $this->assertSame(Webhook::TOLERANCE_SECONDS, 300);
    }

    public function test_the_middleware_alias_is_registered(): void
    {
        $this->assertArrayHasKey('hadir.webhook', $this->app['router']->getMiddleware());
    }
}
