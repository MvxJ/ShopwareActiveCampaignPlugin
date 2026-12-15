<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Health;

use Mvx\ActiveCampaign\Health\HealthEvaluator;
use Mvx\ActiveCampaign\Health\HealthLevel;
use Mvx\ActiveCampaign\Health\HealthThresholds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HealthEvaluator::class)]
#[CoversClass(HealthThresholds::class)]
final class HealthEvaluatorTest extends TestCase
{
    private const NOW = '2026-12-01T10:00:00+00:00';

    /**
     * @return iterable<string, array{string, string|null, int, int, array<string, array{depth: int|null, oldestAgeSeconds: int|null}>, HealthLevel}>
     */
    public static function cases(): iterable
    {
        yield 'healthy' => ['ok', null, 0, 0, [], HealthLevel::Ok];
        yield 'invalid credentials' => ['invalid_credentials', null, 0, 0, [], HealthLevel::Critical];
        yield 'unreadable credentials' => ['credentials_unreadable', null, 0, 0, [], HealthLevel::Critical];
        yield 'unreachable for a short time' => ['unreachable', '2026-12-01T09:50:00+00:00', 0, 0, [], HealthLevel::Warning];
        yield 'unreachable longer than the alert time' => ['unreachable', '2026-12-01T09:00:00+00:00', 0, 0, [], HealthLevel::Critical];
        yield 'failed at the limit' => ['ok', null, 100, 0, [], HealthLevel::Ok];
        yield 'failed above the limit' => ['ok', null, 101, 0, [], HealthLevel::Warning];
        yield 'given up' => ['ok', null, 1, 1, [], HealthLevel::Warning];
        yield 'old message' => ['ok', null, 0, 0, ['activecampaign' => ['depth' => 3, 'oldestAgeSeconds' => 3601]], HealthLevel::Warning];
        yield 'very old message' => ['ok', null, 0, 0, ['activecampaign_bulk' => ['depth' => 3, 'oldestAgeSeconds' => 4 * 3600 + 1]], HealthLevel::Critical];
        yield 'unknown age' => ['ok', null, 0, 0, ['activecampaign' => ['depth' => null, 'oldestAgeSeconds' => null]], HealthLevel::Ok];
        yield 'failure transport is ignored' => ['ok', null, 0, 0, ['failed' => ['depth' => 50, 'oldestAgeSeconds' => 999999]], HealthLevel::Ok];
    }

    /**
     * @param array<string, array{depth: int|null, oldestAgeSeconds: int|null}> $queues
     */
    #[DataProvider('cases')]
    public function testLevel(string $status, ?string $unhealthySince, int $failed, int $givenUp, array $queues, HealthLevel $expected): void
    {
        $report = HealthEvaluator::evaluate([self::state($status, $unhealthySince, $failed, $givenUp)], $queues, new HealthThresholds(100, 60, 30), new \DateTimeImmutable(self::NOW));

        static::assertSame($expected, $report->level, $report->summary());
    }

    public function testWithoutAlertTimeAnOutageStaysWarning(): void
    {
        $state = self::state('unreachable', '2026-11-01T09:00:00+00:00', 0, 0);
        $state['lastTestError'] = 'timeout';
        $report = HealthEvaluator::evaluate([$state], [], new HealthThresholds(100, 60, 0), new \DateTimeImmutable(self::NOW));

        static::assertSame(HealthLevel::Warning, $report->level);
        static::assertStringContainsString('Shop: unreachable for 43260 min', $report->summary());
        static::assertStringContainsString('(timeout)', $report->summary());
    }

    public function testNoActiveConnectionIsOk(): void
    {
        $report = HealthEvaluator::evaluate([], [], new HealthThresholds(), new \DateTimeImmutable(self::NOW));

        static::assertSame(HealthLevel::Ok, $report->level);
        static::assertSame('no active connection', $report->checks[0]->message);
    }

    /**
     * @return array{id: string, name: string, active: bool, status: string, accountName: string|null, lastTestedAt: string|null, lastTestError: string|null, unhealthySince: string|null, healthAlertedAt: string|null, totals: array{pending: int, synced: int, failed: int, skipped: int, givenUp: int}, types: array<string, array{pending: int, synced: int, failed: int, skipped: int, givenUp: int, lastSyncedAt: string|null}>, latestRun: array<string, mixed>|null}
     */
    private static function state(string $status, ?string $unhealthySince, int $failed, int $givenUp): array
    {
        return [
            'id' => 'c1', 'name' => 'Shop', 'active' => true, 'status' => $status, 'accountName' => null, 'lastTestedAt' => null,
            'lastTestError' => null, 'unhealthySince' => $unhealthySince, 'healthAlertedAt' => null,
            'totals' => ['pending' => 0, 'synced' => 0, 'failed' => $failed, 'skipped' => 0, 'givenUp' => $givenUp], 'types' => [], 'latestRun' => null,
        ];
    }
}
