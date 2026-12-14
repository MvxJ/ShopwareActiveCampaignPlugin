<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\RateLimit;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Remembers that ActiveCampaign answered 429 for an account, so that every worker sharing the
 * cache pauses that account until Retry-After has passed.
 */
final readonly class CooldownRegistry
{
    public function __construct(
        private CacheItemPoolInterface $pool,
        private ClockInterface $clock,
    ) {
    }

    public function pause(string $accountKey, float $seconds): void
    {
        if ($seconds <= 0) {
            return;
        }

        $item = $this->pool->getItem(self::cacheKey($accountKey));
        $current = $item->get();
        $until = max(\is_float($current) ? $current : 0.0, self::timestamp($this->clock) + $seconds);

        $item->set($until);
        $item->expiresAfter((int) ceil($seconds) + 1);
        $this->pool->save($item);
    }

    /**
     * Seconds until the account may be called again; 0 when it is not paused.
     */
    public function remaining(string $accountKey): float
    {
        $until = $this->pool->getItem(self::cacheKey($accountKey))->get();
        if (!\is_float($until)) {
            return 0.0;
        }

        return max(0.0, $until - self::timestamp($this->clock));
    }

    public static function timestamp(ClockInterface $clock): float
    {
        return (float) $clock->now()->format('U.u');
    }

    private static function cacheKey(string $accountKey): string
    {
        return 'cooldown.' . hash('xxh128', strtolower($accountKey));
    }
}
