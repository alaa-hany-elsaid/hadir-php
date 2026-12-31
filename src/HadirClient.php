<?php

declare(strict_types=1);

namespace HadirChat;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Message\ResponseInterface;

/**
 * The Hadir API v1 client.
 *
 *   $hadir = new HadirClient(getenv('HADIR_KEY'), getenv('HADIR_SECRET'));
 *   $hadir->commerce()->putOrder('A-1001', ['status' => 'confirmed', ...]);
 *   $hadir->messaging()->sendMessage(['conversation_id' => 1842, 'text' => 'أهلًا']);
 *
 * With a signing secret every call is signed (X-Hadir-Timestamp, X-Hadir-Signature);
 * with an automation key («مفتاح الأتمتة», bearer only) pass no secret. Every write
 * carries an Idempotency-Key (yours, or one made per call) and is retried on
 * network errors, 409 idempotency_in_progress / conflict, 429 and 5xx with a
 * growing wait and Retry-After, signed again each time with the SAME key, so
 * a retry never runs twice. Refusals throw HadirException.
 */
final class HadirClient
{
    public const VERSION = '0.2.0';

    public const BASE_URL = 'https://app.hadir.chat';

    private ClientInterface $http;

    /** @var callable(float): void */
    private $sleep;

    /**
     * @param  array{base_url?: string, max_retries?: int, timeout?: float, http?: ClientInterface, sleep?: callable(float): void, clock?: callable(): int}  $options
     */
    public function __construct(
        private readonly string $key,
        #[\SensitiveParameter] private readonly ?string $secret = null,
        private readonly array $options = [],
    ) {
        $this->http = $options['http'] ?? new Guzzle(['timeout' => $options['timeout'] ?? 30, 'http_errors' => false]);
        $this->sleep = $options['sleep'] ?? static fn (float $seconds) => usleep((int) ($seconds * 1_000_000));
    }

    public function commerce(): Commerce
    {
        return new Commerce($this);
    }

    public function messaging(): Messaging
    {
        return new Messaging($this);
    }

    /** Invoices, balances and payments from the connected accounting systems; writes work for Odoo and ERPNext only. */
    public function accounting(): Accounting
    {
        return new Accounting($this);
    }

    /**
     * One signed call. `$path` is relative to /api/v1/hadir, e.g. "/commerce/orders/A-1001".
     *
     * @param  array<string, mixed>|null  $body
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, ?array $body = null, array $query = [], ?string $idempotencyKey = null): array
    {
        $method = strtoupper($method);
        $full = '/api/v1/hadir'.$path.($query === [] ? '' : '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        $raw = $body === null ? '' : (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $write = in_array($method, ['POST', 'PUT', 'PATCH'], true);
        $idempotencyKey ??= $write ? 'sdk-php-'.bin2hex(random_bytes(12)) : null;
        $attempts = max(1, (int) ($this->options['max_retries'] ?? 3) + 1);

        for ($attempt = 1; ; $attempt++) {
            $ts = (string) (($this->options['clock'] ?? 'time')());
            $headers = [
                'Authorization' => 'Bearer '.$this->key,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'User-Agent' => 'hadir-php/'.self::VERSION,
            ];
            // An automation key («مفتاح الأتمتة») is bearer only; every other key signs each attempt.
            if ($this->secret !== null && $this->secret !== '') {
                $headers['X-Hadir-Timestamp'] = $ts;
                $headers['X-Hadir-Signature'] = Signer::request($this->secret, $ts, $method, $full, $raw);
            }
            if ($idempotencyKey !== null) {
                $headers['Idempotency-Key'] = $idempotencyKey;
            }

            try {
                $response = $this->http->send(new Request($method, rtrim($this->options['base_url'] ?? self::BASE_URL, '/').$full, $headers, $raw === '' ? null : $raw));
            } catch (ConnectException $e) {
                if ($attempt >= $attempts) {
                    throw new HadirException('network', 0, 'Could not reach the Hadir API: '.$e->getMessage(), previous: $e);
                }
                ($this->sleep)($this->backoff($attempt, null));

                continue;
            }

            $status = $response->getStatusCode();
            if ($status < 400) {
                $decoded = json_decode((string) $response->getBody(), true);

                return is_array($decoded) ? $decoded : [];
            }
            $retryAfter = $this->retryAfter($response);
            if ($attempt < $attempts && ($status === 409 || $status === 429 || $status >= 500)) {
                ($this->sleep)($this->backoff($attempt, $retryAfter));

                continue;
            }
            throw $this->error($response, $retryAfter);
        }
    }

    private function backoff(int $attempt, ?int $retryAfter): float
    {
        return $retryAfter !== null ? (float) min($retryAfter, 60) : min(2 ** ($attempt - 1), 30) + random_int(0, 250) / 1000;
    }

    private function retryAfter(ResponseInterface $response): ?int
    {
        $value = $response->getHeaderLine('Retry-After');

        return ctype_digit($value) ? (int) $value : null;
    }

    private function error(ResponseInterface $response, ?int $retryAfter): HadirException
    {
        $json = json_decode((string) $response->getBody(), true);
        $error = is_array($json) && is_array($json['error'] ?? null) ? $json['error'] : [];

        return new HadirException(
            errorCode: (string) ($error['code'] ?? 'http_'.$response->getStatusCode()),
            status: $response->getStatusCode(),
            message: (string) ($error['message'] ?? $error['message_en'] ?? 'HTTP '.$response->getStatusCode()),
            messageAr: $error['message_ar'] ?? null,
            messageEn: $error['message_en'] ?? null,
            details: is_array($error['details'] ?? null) ? $error['details'] : null,
            retryAfter: $retryAfter,
        );
    }
}
