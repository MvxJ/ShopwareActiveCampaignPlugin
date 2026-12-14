<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Http;

/**
 * Short in-process retries. Longer waits are the job of the message queue.
 */
final readonly class RetryPolicy
{
    public function __construct(
        public int $maxAttempts = 3,
        public int $baseDelayMs = 500,
        public int $maxDelayMs = 4000,
        public float $jitter = 0.2,
        /** A 429 is retried once in-process when Retry-After is at most this many seconds. */
        public int $maxInlineRetryAfterSeconds = 5,
    ) {
    }

    /**
     * Backoff in seconds before attempt $attempt + 1: base * 2^(attempt - 1) +- jitter, capped.
     */
    public function delaySeconds(int $attempt): float
    {
        $delay = min($this->maxDelayMs, $this->baseDelayMs * 2 ** max(0, $attempt - 1));
        $factor = 1 + $this->jitter * (random_int(-1000, 1000) / 1000);

        return min($this->maxDelayMs, $delay * $factor) / 1000;
    }
}
