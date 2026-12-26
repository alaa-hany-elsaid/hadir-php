<?php

declare(strict_types=1);

namespace HadirChat;

/**
 * Verify a callback or an event from Hadir, then read it.
 *
 *   $event = Webhook::constructEvent($rawBody, $headers['X-Hadir-Timestamp'], $headers['X-Hadir-Signature'], $secret);
 *
 * Use the raw body exactly as received (before any JSON parsing). Drop
 * repeats by the `X-Hadir-Delivery` header: a retry carries the same id.
 */
final class Webhook
{
    public const TOLERANCE_SECONDS = 300;

    public static function verify(string $rawBody, ?string $timestamp, ?string $signature, string $secret, int $tolerance = self::TOLERANCE_SECONDS, ?int $now = null): bool
    {
        if ($timestamp === null || $signature === null || ! ctype_digit($timestamp)) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $timestamp) > $tolerance) {
            return false;
        }

        return hash_equals(Signer::webhook($secret, $timestamp, $rawBody), $signature);
    }

    /**
     * @return array<string, mixed> the event envelope: event, api_version, id, occurred_at, data
     *
     * @throws HadirException when the signature or the timestamp does not check out
     */
    public static function constructEvent(string $rawBody, ?string $timestamp, ?string $signature, string $secret, int $tolerance = self::TOLERANCE_SECONDS): array
    {
        if (! self::verify($rawBody, $timestamp, $signature, $secret, $tolerance)) {
            throw new HadirException('signature_invalid', 401, 'The webhook signature does not match.');
        }
        $event = json_decode($rawBody, true);
        if (! is_array($event)) {
            throw new HadirException('invalid_json', 400, 'The webhook body is not valid JSON.');
        }

        return $event;
    }
}
