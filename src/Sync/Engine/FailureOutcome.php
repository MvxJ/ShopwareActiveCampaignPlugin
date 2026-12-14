<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

/**
 * What the engine does after an error.
 */
enum FailureOutcome: string
{
    /** 429: stop the batch and requeue the remaining records after Retry-After; attempts unchanged. */
    case RateLimited = 'rate_limited';
    /** Temporary error (5xx, 408, network, credentials unavailable): failed, retried with backoff. */
    case Retry = 'retry';
    /** Account-wide error (401/403, 402): stop the batch, every record failed with backoff. */
    case AccountBlocked = 'account_blocked';
    /** The same payload fails again (422, 404, 413, other 4xx): failed, not retried. */
    case GiveUp = 'give_up';
    /** Unexpected error in a builder or writer: failed with backoff and logged as error. */
    case Internal = 'internal';

    public function stopsBatch(): bool
    {
        return $this === self::RateLimited || $this === self::AccountBlocked;
    }
}
