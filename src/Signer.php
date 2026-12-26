<?php

declare(strict_types=1);

namespace HadirChat;

/**
 * Hadir API v1 signatures.
 *
 * Requests:  sha256=hex(HMAC-SHA256(signing_secret, "{timestamp}.{METHOD}.{path?query}.{raw body}"))
 * Webhooks:  sha256=hex(HMAC-SHA256(webhook_secret, "{timestamp}.{raw body}"))
 */
final class Signer
{
    public static function request(string $secret, string $timestamp, string $method, string $pathWithQuery, string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.strtoupper($method).'.'.$pathWithQuery.'.'.$body, $secret);
    }

    public static function webhook(string $secret, string $timestamp, string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
