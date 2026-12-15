<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\RateLimit;

use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Api\RateLimit\RateLimitBucket;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(AccountRateLimiter::class)]
#[CoversClass(CooldownRegistry::class)]
final class AccountRateLimiterTest extends TestCase
{
    private MockClock $clock;

    private CooldownRegistry $cooldowns;

    private AccountRateLimiter $limiter;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-14 12:00:00');
        $pool = new ArrayAdapter();
        $this->cooldowns = new CooldownRegistry($pool, $this->clock);
        $this->limiter = new AccountRateLimiter($pool, new LockFactory(new InMemoryStore()), $this->clock, $this->cooldowns);
    }

    public function testSpacesRequestsSoThatNoRollingSecondHasMoreThanFive(): void
    {
        $times = [];
        for ($i = 0; $i < 40; ++$i) {
            $this->limiter->acquire('example.api-us1.com');
            $times[] = $this->now();
        }

        // 4 per second steady: 40 requests take 39 intervals of 250 ms
        static::assertEqualsWithDelta(9.75, end($times) - $times[0], 0.0001);
        static::assertLessThanOrEqual(5, self::maxPerRollingSecond($times));
    }

    public function testAccountsAreIndependent(): void
    {
        $start = $this->now();
        $this->limiter->acquire('one.api-us1.com');
        $this->limiter->acquire('two.api-us1.com');
        $this->limiter->acquire('ONE.api-us1.com');

        static::assertEqualsWithDelta(0.25, $this->now() - $start, 0.0001);
    }

    public function testBulkBucketIsTakenInAddition(): void
    {
        $start = $this->now();
        $this->limiter->acquire('example.api-us1.com', RateLimitBucket::BulkImportSingle);
        $this->limiter->acquire('example.api-us1.com', RateLimitBucket::BulkImportSingle);

        static::assertEqualsWithDelta(3.0, $this->now() - $start, 0.0001);
    }

    public function testCooldownBlocksTheAccount(): void
    {
        $this->cooldowns->pause('example.api-us1.com', 2);
        $start = $this->now();
        $this->limiter->acquire('example.api-us1.com');

        static::assertEqualsWithDelta(2.0, $this->now() - $start, 0.0001);
    }

    public function testLongCooldownThrows(): void
    {
        $this->cooldowns->pause('example.api-us1.com', 30);

        try {
            $this->limiter->acquire('example.api-us1.com');
            static::fail('Expected RateLimitedException');
        } catch (RateLimitedException $e) {
            static::assertSame(30, $e->retryAfterSeconds());
            static::assertTrue($e->isRetryable());
        }
    }

    public function testWaitLongerThanMaxWaitThrows(): void
    {
        $slow = new AccountRateLimiter(new ArrayAdapter(), new LockFactory(new InMemoryStore()), $this->clock, $this->cooldowns, ['default' => 6000], 5.0);
        $slow->acquire('example.api-us1.com');

        $this->expectException(RateLimitedException::class);
        $slow->acquire('example.api-us1.com');
    }

    private function now(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }

    /**
     * @param list<float> $times
     */
    public static function maxPerRollingSecond(array $times): int
    {
        return self::maxPerWindow($times, 1.0);
    }

    /**
     * Most requests within any window of the given length.
     *
     * @param list<float> $times
     */
    public static function maxPerWindow(array $times, float $seconds): int
    {
        sort($times);
        $max = 0;
        $count = \count($times);
        for ($i = 0, $j = 0; $i < $count; ++$i) {
            while ($times[$i] - $times[$j] > $seconds) {
                ++$j;
            }
            $max = max($max, $i - $j + 1);
        }

        return $max;
    }
}
