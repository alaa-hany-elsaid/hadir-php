<?php

declare(strict_types=1);

namespace HadirChat\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use HadirChat\HadirClient;
use HadirChat\HadirException;
use HadirChat\Models\Order;
use HadirChat\Signer;
use HadirChat\Webhook;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    /** @var list<array{request: Request}> */
    private array $history = [];

    private function client(array $responses, array $options = [], ?string $secret = 'test-secret'): HadirClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new HadirClient('hdr_test_key', $secret, $options + ['http' => new Client(['handler' => $stack, 'http_errors' => false]), 'sleep' => fn () => null]);
    }

    public function test_it_signs_the_exact_bytes_it_sends(): void
    {
        $client = $this->client([new Response(201, [], '{"order":{"id":"A-1001","status":"confirmed"}}')]);

        $answer = $client->commerce()->putOrder('A-1001', ['status' => 'confirmed', 'customer' => ['name' => 'سارة', 'phone' => '+966555000111']]);

        $req = $this->history[0]['request'];
        $body = (string) $req->getBody();
        $ts = $req->getHeaderLine('X-Hadir-Timestamp');
        $this->assertSame('PUT', $req->getMethod());
        $this->assertSame('/api/v1/hadir/commerce/orders/A-1001', $req->getUri()->getPath());
        $this->assertSame('Bearer hdr_test_key', $req->getHeaderLine('Authorization'));
        $this->assertSame('sha256='.hash_hmac('sha256', "{$ts}.PUT./api/v1/hadir/commerce/orders/A-1001.{$body}", 'test-secret'), $req->getHeaderLine('X-Hadir-Signature'));
        $this->assertStringContainsString('سارة', $body, 'UTF-8 sent unescaped');
        $this->assertStringStartsWith('sdk-php-', $req->getHeaderLine('Idempotency-Key'));
        $this->assertSame('confirmed', Order::fromArray($answer['order'])->status);
    }

    public function test_accounting_payment_is_signed_under_accounting_with_the_callers_key(): void
    {
        $client = $this->client([new Response(201, [], '{"payment":{"id":"PBNK1/2026/00004","duplicate":false}}')]);

        $answer = $client->accounting()->recordAccountingPayment(7, 'INV/2026/00013', ['amount_minor' => 35000, 'currency' => 'SAR', 'reference' => 'FT1'], 'bank-FT1');

        $req = $this->history[0]['request'];
        $path = '/api/v1/hadir/accounting/connections/7/invoices/INV%2F2026%2F00013/payments';
        $this->assertSame($path, $req->getUri()->getPath());
        $this->assertSame('bank-FT1', $req->getHeaderLine('Idempotency-Key'));
        $ts = $req->getHeaderLine('X-Hadir-Timestamp');
        $this->assertSame('sha256='.hash_hmac('sha256', "{$ts}.POST.{$path}.".(string) $req->getBody(), 'test-secret'), $req->getHeaderLine('X-Hadir-Signature'));
        $this->assertFalse($answer['payment']['duplicate']);
    }

    public function test_accounting_customer_search_sends_one_filter(): void
    {
        $client = $this->client([new Response(200, [], '{"customers":[]}')]);
        $client->accounting()->findAccountingCustomers(7, ['phone' => '+966500000009']);
        $this->assertSame('phone=%2B966500000009', $this->history[0]['request']->getUri()->getQuery());
    }

    public function test_query_strings_are_signed_and_reads_have_no_idempotency_key(): void
    {
        $client = $this->client([new Response(200, [], '{"events":[]}')]);
        $client->commerce()->commerceEvents(['limit' => 10]);

        $req = $this->history[0]['request'];
        $ts = $req->getHeaderLine('X-Hadir-Timestamp');
        $this->assertSame('limit=10', $req->getUri()->getQuery());
        $this->assertSame(Signer::request('test-secret', $ts, 'GET', '/api/v1/hadir/commerce/events?limit=10', ''), $req->getHeaderLine('X-Hadir-Signature'));
        $this->assertFalse($req->hasHeader('Idempotency-Key'));
    }

    public function test_retries_keep_the_same_idempotency_key_and_sign_again(): void
    {
        $clock = 1700000000;
        $client = $this->client([
            new ConnectException('reset', new Request('PUT', '/')),
            new Response(503, [], '{"error":{"code":"internal"}}'),
            new Response(429, ['Retry-After' => '2'], '{"error":{"code":"rate_limited"}}'),
            new Response(200, [], '{"order":{"id":"A-1"}}'),
        ], ['clock' => function () use (&$clock) { return $clock++; }]);

        $client->commerce()->putOrder('A-1', ['status' => 'shipped'], 'order-A-1-v2');

        $this->assertCount(4, $this->history);
        $keys = array_map(fn ($h) => $h['request']->getHeaderLine('Idempotency-Key'), $this->history);
        $this->assertSame(['order-A-1-v2'], array_values(array_unique($keys)));
        $sigs = array_map(fn ($h) => $h['request']->getHeaderLine('X-Hadir-Signature'), $this->history);
        $this->assertCount(4, array_unique($sigs), 'each attempt is signed again (new timestamp)');
    }

    public function test_refusals_become_typed_exceptions_without_retrying_4xx(): void
    {
        $client = $this->client([new Response(422, [], '{"error":{"code":"outside_window","message":"انتهت نافذة الرد","message_ar":"انتهت نافذة الرد","message_en":"The reply window has closed.","details":{"conversation_id":1842}}}')]);

        try {
            $client->messaging()->sendMessage(['conversation_id' => 1842, 'text' => 'مرحبا']);
            $this->fail('expected HadirException');
        } catch (HadirException $e) {
            $this->assertSame('outside_window', $e->errorCode);
            $this->assertSame(422, $e->status);
            $this->assertSame('The reply window has closed.', $e->messageEn);
            $this->assertSame(['conversation_id' => 1842], $e->details);
        }
        $this->assertCount(1, $this->history);
    }

    public function test_webhook_verification(): void
    {
        $body = '{"event":"order.cod_confirmed","data":{"order_id":"A-1001","note":"تم"}}';
        $ts = (string) time();
        $sig = Signer::webhook('cb-secret', $ts, $body);

        $this->assertTrue(Webhook::verify($body, $ts, $sig, 'cb-secret'));
        $this->assertFalse(Webhook::verify($body.' ', $ts, $sig, 'cb-secret'), 'tampered body');
        $this->assertFalse(Webhook::verify($body, (string) (time() - 600), Signer::webhook('cb-secret', (string) (time() - 600), $body), 'cb-secret'), 'old timestamp');
        $this->assertSame('order.cod_confirmed', Webhook::constructEvent($body, $ts, $sig, 'cb-secret')['event']);
        $this->expectException(HadirException::class);
        Webhook::constructEvent($body, $ts, 'sha256=00', 'cb-secret');
    }
    // 0.2.0: an automation key («مفتاح الأتمتة») is bearer only — no secret, no signature headers.
    public function test_an_automation_key_sends_the_bearer_alone(): void
    {
        $client = $this->client([new Response(201, [], '{"message":{"id":1}}')], [], null);
        $client->messaging()->sendMessage(['conversation_id' => 7, 'text' => 'hi']);
        $req = $this->history[0]['request'];
        $this->assertSame('Bearer hdr_test_key', $req->getHeaderLine('Authorization'));
        $this->assertFalse($req->hasHeader('X-Hadir-Signature'));
        $this->assertFalse($req->hasHeader('X-Hadir-Timestamp'));
        $this->assertStringStartsWith('sdk-php-', $req->getHeaderLine('Idempotency-Key'));
    }
}
