<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Health;

use Mvx\ActiveCampaign\Health\HealthCheck;
use Mvx\ActiveCampaign\Health\HealthLevel;
use Mvx\ActiveCampaign\Health\HealthReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HealthLevel::class)]
#[CoversClass(HealthReport::class)]
final class HealthLevelTest extends TestCase
{
    public function testExitCodesFollowTheMonitoringConvention(): void
    {
        static::assertSame([0, 1, 2, 3], array_map(static fn (HealthLevel $level): int => $level->exitCode(), [HealthLevel::Ok, HealthLevel::Warning, HealthLevel::Critical, HealthLevel::Unknown]));
    }

    public function testWorstLevelWins(): void
    {
        static::assertSame(HealthLevel::Ok, HealthLevel::worst());
        static::assertSame(HealthLevel::Warning, HealthLevel::worst(HealthLevel::Ok, HealthLevel::Warning));
        static::assertSame(HealthLevel::Unknown, HealthLevel::worst(HealthLevel::Warning, HealthLevel::Unknown));
        static::assertSame(HealthLevel::Critical, HealthLevel::worst(HealthLevel::Unknown, HealthLevel::Critical, HealthLevel::Ok));
    }

    public function testSummaryListsTheFailingChecksOnly(): void
    {
        $now = new \DateTimeImmutable('2026-12-01T10:00:00+00:00');
        $report = new HealthReport([
            new HealthCheck('a', HealthLevel::Ok, 'fine'),
            new HealthCheck('b', HealthLevel::Warning, 'Shop: 140 failed records retrying (max 100)', 140),
        ], $now);

        static::assertSame(HealthLevel::Warning, $report->level);
        static::assertSame('ACTIVECAMPAIGN WARNING - Shop: 140 failed records retrying (max 100)', $report->summary());
        static::assertSame('ACTIVECAMPAIGN OK - all checks passed', (new HealthReport([], $now))->summary());
        static::assertSame('unknown', HealthReport::unknown('db down', $now)->toArray()['level']);
        static::assertSame(140, $report->toArray()['checks'][1]['value']);
    }
}
