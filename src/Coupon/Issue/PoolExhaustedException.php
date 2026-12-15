<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Issue;

/**
 * No free code, also after an inline refill. Temporary: the operation is retried with backoff
 * (Sync\Engine\OperationRetrier) while the pool is refilled.
 */
final class PoolExhaustedException extends \RuntimeException
{
    public static function of(string $campaignKey): self
    {
        return new self(\sprintf('The code pool of coupon campaign "%s" is exhausted.', $campaignKey));
    }
}
