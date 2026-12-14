<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Sync\Engine;

use Mvx\ActiveCampaign\Sync\Engine\SyncRetryPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SyncRetryPolicy::class)]
final class SyncRetryPolicyTest extends TestCase
{
    public function testDelaysGrowWithJitterAndGiveUpAfterTheLast(): void
    {
        $policy = new SyncRetryPolicy([60, 300, 1800, 7200, 43200]);

        static::assertSame(6, $policy->maxAttempts());
        foreach ([60, 300, 1800, 7200, 43200] as $attemptsBefore => $delay) {
            for ($i = 0; $i < 20; ++$i) {
                $actual = $policy->delaySeconds($attemptsBefore);
                static::assertNotNull($actual);
                static::assertGreaterThanOrEqual((int) round($delay * 0.9), $actual);
                static::assertLessThanOrEqual((int) round($delay * 1.1), $actual);
            }
        }

        static::assertNull($policy->delaySeconds(5));
        static::assertNull($policy->nextAttemptAt(5, new \DateTimeImmutable()));
    }

    public function testNextAttemptIsRelativeToNow(): void
    {
        $now = new \DateTimeImmutable('2026-12-01 10:00:00');
        $next = (new SyncRetryPolicy([100]))->nextAttemptAt(0, $now);

        static::assertNotNull($next);
        static::assertGreaterThanOrEqual(90, $next->getTimestamp() - $now->getTimestamp());
        static::assertLessThanOrEqual(110, $next->getTimestamp() - $now->getTimestamp());
    }

    public function testRateLimitDelayWaitsAtLeastRetryAfter(): void
    {
        $policy = new SyncRetryPolicy([60]);

        for ($i = 0; $i < 20; ++$i) {
            $delay = $policy->rateLimitDelayMs(30);
            static::assertGreaterThanOrEqual(30000, $delay);
            static::assertLessThanOrEqual(31000, $delay);
        }
        static::assertGreaterThanOrEqual(1000, $policy->rateLimitDelayMs(0));
    }
}
