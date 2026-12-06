<?php

namespace App\Pixelforge;

use RuntimeException;

/**
 * An error answer from Pixelforge, or no answer at all.
 */
final class PixelforgeException extends RuntimeException
{
    /** Errors after which the same request may succeed later. */
    private const array RETRYABLE_CODES = [
        'overloaded',
        'rate_limit_exceeded',
        'concurrency_limit_exceeded',
        'connection_error',
    ];

    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?int $status = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function connectionFailed(string $message): self
    {
        return new self('connection_error', $message);
    }

    public function isRetryable(): bool
    {
        return in_array($this->errorCode, self::RETRYABLE_CODES, true)
            || ($this->status !== null && $this->status >= 500);
    }

    /**
     * True when Pixelforge may have created the generation even though we got
     * no answer, so only a retry with the same Idempotency-Key can tell.
     */
    public function isAmbiguous(): bool
    {
        return $this->errorCode === 'connection_error'
            || ($this->status !== null && $this->status >= 500 && $this->errorCode !== 'overloaded');
    }
}
