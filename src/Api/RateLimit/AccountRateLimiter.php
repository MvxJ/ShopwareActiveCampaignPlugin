<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\RateLimit;

use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Rate limiter shared by all workers that share the cache pool and the lock store.
 *
 * Every request reserves the next free time slot of its account; slots are at least the bucket
 * interval apart (default 250 ms). This allows 4 requests per second steady and never more than 5
 * in any rolling second, below the 5 req/s limit of ActiveCampaign. The slot is reserved under a
 * lock; the caller then sleeps until its slot. When the wait would exceed $maxWaitSeconds, a
 * RateLimitedException is thrown instead of blocking the worker, and the message goes back to
 * the queue.
 *
 * A spacing limiter is used instead of the token bucket of symfony/rate-limiter because the
 * latter only refills in whole seconds: 4 req/s with a burst of 1 cannot be expressed with it.
 */
final readonly class AccountRateLimiter
{
    /**
     * @param array<string, int> $bucketIntervalsMs interval per RateLimitBucket value
     */
    public function __construct(
        private CacheItemPoolInterface $pool,
        private LockFactory $lockFactory,
        private ClockInterface $clock,
        private CooldownRegistry $cooldowns,
        private array $bucketIntervalsMs = [
            'default' => 250,
            'bulk_import_multi' => 600,
            'bulk_import_single' => 3000,
        ],
        private float $maxWaitSeconds = 5.0,
    ) {
    }

    /**
     * Blocks until the request may be sent.
     *
     * @throws RateLimitedException when the account is paused or the wait would be too long
     */
    public function acquire(string $accountKey, RateLimitBucket $bucket = RateLimitBucket::Default): void
    {
        $cooldown = $this->cooldowns->remaining($accountKey);
        if ($cooldown > $this->maxWaitSeconds) {
            throw new RateLimitedException(
                \sprintf('ActiveCampaign account is paused for %.1f s after HTTP 429.', $cooldown),
                (int) ceil($cooldown),
            );
        }

        if ($cooldown > 0) {
            $this->clock->sleep($cooldown);
        }

        if ($bucket !== RateLimitBucket::Default) {
            $this->clock->sleep($this->reserve($accountKey, $bucket));
        }

        $this->clock->sleep($this->reserve($accountKey, RateLimitBucket::Default));
    }

    public function intervalSeconds(RateLimitBucket $bucket): float
    {
        return ($this->bucketIntervalsMs[$bucket->value] ?? $this->bucketIntervalsMs['default'] ?? 250) / 1000;
    }

    /**
     * Reserves the next slot and returns the seconds to wait for it.
     */
    private function reserve(string $accountKey, RateLimitBucket $bucket): float
    {
        $key = 'slot.' . $bucket->value . '.' . hash('xxh128', strtolower($accountKey));
        $interval = $this->intervalSeconds($bucket);

        $lock = $this->lockFactory->createLock('mvx_active_campaign.rate_limit.' . $key, 10.0);
        $lock->acquire(true);

        try {
            $item = $this->pool->getItem($key);
            $next = $item->get();
            $now = CooldownRegistry::timestamp($this->clock);
            $slot = max($now, \is_float($next) ? $next : 0.0);
            $wait = $slot - $now;

            if ($wait > $this->maxWaitSeconds) {
                throw new RateLimitedException(
                    \sprintf('Local rate limit for ActiveCampaign (%s) would wait %.1f s.', $bucket->value, $wait),
                    max(1, (int) ceil($wait)),
                );
            }

            $item->set($slot + $interval);
            $item->expiresAfter((int) ceil($wait + $interval) + 1);
            $this->pool->save($item);
        } finally {
            $lock->release();
        }

        return $wait;
    }
}
