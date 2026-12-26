<?php

declare(strict_types=1);

namespace HadirChat;

use RuntimeException;

/**
 * A refusal from the Hadir API (or a network failure after the retries).
 *
 * Branch on `$e->errorCode` (e.g. `validation_failed`, `outside_window`),
 * never on the message. Codes are only ever added, never renamed.
 */
final class HadirException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|null  $details
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        string $message,
        public readonly ?string $messageAr = null,
        public readonly ?string $messageEn = null,
        public readonly ?array $details = null,
        public readonly ?int $retryAfter = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }
}
