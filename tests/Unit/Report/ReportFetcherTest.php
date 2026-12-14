<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Report;

use Mvx\ActiveCampaign\Report\AttributionReader;
use Mvx\ActiveCampaign\Report\ReportFetcher;
use Mvx\ActiveCampaign\Report\ReportKind;
use Mvx\ActiveCampaign\Report\RequestBudget;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportFetcher::class)]
#[CoversClass(RequestBudget::class)]
#[CoversClass(AttributionReader::class)]
final class ReportFetcherTest extends TestCase
{
    private const NOW = '2026-12-14 12:00:00';

    public function testCampaignsAreNormalisedAndStopAtTheMaximumAge(): void
    {
        $env = (new ApiTestEnvironment())->queue(ApiTestEnvironment::json(['campaigns' => [
            ['id' => '7', 'name' => 'December', 'status' => '5', 'type' => 'single', 'sdate' => '2026-12-01T09:00:00-06:00', 'send_amt' => '200', 'uniqueopens' => '80', 'opens' => '120', 'uniquelinkclicks' => '20', 'linkclicks' => '25', 'unsubscribes' => '2', 'hardbounces' => '1', 'softbounces' => '3'],
            ['id' => '6', 'name' => 'Draft', 'sdate' => null],
            ['id' => '5', 'name' => 'Old', 'sdate' => '2025-01-01T09:00:00-06:00', 'send_amt' => '10'],
        ], 'meta' => ['total' => '300']]));

        $rows = (new ReportFetcher())->fetch(ReportKind::Campaign, $env->rest(), new RequestBudget(25), new \DateTimeImmutable(self::NOW));

        static::assertCount(2, $rows, 'the campaign older than a year ends the paging');
        static::assertSame('7', $rows[0]->remoteId);
        static::assertSame(200, $rows[0]->metrics['sent']);
        static::assertSame(80, $rows[0]->metrics['uniqueOpens']);
        static::assertSame(20, $rows[0]->metrics['uniqueClicks']);
        static::assertSame('5', $rows[0]->status);
        static::assertSame('2026-12-01', $rows[0]->sentAt?->format('Y-m-d'));
        static::assertNull($rows[1]->sentAt);
        static::assertSame(0, $rows[1]->metrics['sent']);
        static::assertCount(1, $env->requests);
        static::assertStringContainsString('orders[sdate]=DESC', $env->requests[0]['url']);
    }

    public function testPagingStopsAtThePageCapAndTheBudget(): void
    {
        $page = static fn (int $from): array => ['automations' => array_map(static fn (int $i): array => ['id' => (string) $i, 'name' => 'A' . $i, 'status' => '1', 'entered' => '10', 'exited' => '4'], range($from, $from + 99)), 'meta' => ['total' => '10000']];
        $env = (new ApiTestEnvironment())->respondWith(static function () use (&$from, $page) {
            $from = ($from ?? -100) + 100;

            return ApiTestEnvironment::json($page($from));
        });

        $rows = (new ReportFetcher())->fetch(ReportKind::Automation, $env->rest(), new RequestBudget(25), new \DateTimeImmutable(self::NOW));
        static::assertCount(ReportFetcher::AUTOMATION_PAGES * 100, $rows);
        static::assertCount(ReportFetcher::AUTOMATION_PAGES, $env->requests);
        static::assertSame(['entered' => 10, 'exited' => 4], $rows[0]->metrics);

        $budget = new RequestBudget(2);
        $env->requests = [];
        $rows = (new ReportFetcher())->fetch(ReportKind::Automation, $env->rest(), $budget, new \DateTimeImmutable(self::NOW));
        static::assertCount(200, $rows);
        static::assertCount(2, $env->requests);
        static::assertTrue($budget->exhausted());
    }

    public function testGoalsReadTheSuccessMetaAndConversionsTheCounts(): void
    {
        $env = (new ApiTestEnvironment())->queue(
            ApiTestEnvironment::json(['goals' => [['id' => '3', 'name' => 'Purchase', 'seriesid' => '12'], ['id' => '4', 'name' => 'No data', 'seriesid' => '0']], 'meta' => ['total' => '2', 'success' => ['3' => ['completed' => '5', 'entered' => '20', 'rate' => '25']]]]),
            ApiTestEnvironment::json(['conversions' => [['id' => '1', 'name' => 'Signup', 'total' => '42', 'total_last_30days' => '7']], 'meta' => ['total' => '1']]),
        );
        $fetcher = new ReportFetcher();

        $goals = $fetcher->fetch(ReportKind::Goal, $env->rest(), new RequestBudget(25), new \DateTimeImmutable(self::NOW));
        static::assertSame(['completed' => 5, 'entered' => 20], $goals[0]->metrics);
        static::assertSame('12', $goals[0]->parentId);
        static::assertSame(['completed' => 0, 'entered' => 0], $goals[1]->metrics);
        static::assertNull($goals[1]->parentId);
        static::assertStringContainsString('with_success=1', $env->requests[0]['url']);

        $conversions = $fetcher->fetch(ReportKind::Conversion, $env->rest(), new RequestBudget(25), new \DateTimeImmutable(self::NOW));
        static::assertSame(['total' => 42, 'last30Days' => 7], $conversions[0]->metrics);
    }

    public function testRevenueIsReadPerPeriodAndCurrencyAndNeedsADeepDataConnection(): void
    {
        $env = (new ApiTestEnvironment())->always(ApiTestEnvironment::json(['revenueSummary' => [
            ['currency' => 'eur', 'revenue' => 123450, 'orders' => 12, 'customers' => 9],
            ['currency' => 'USD', 'totalRevenue' => '1000', 'orderCount' => '1'],
        ]]));
        $fetcher = new ReportFetcher();

        $budget = new RequestBudget(25);
        static::assertSame([], $fetcher->fetch(ReportKind::Revenue, $env->rest(), $budget, new \DateTimeImmutable(self::NOW)));
        static::assertSame(0, $budget->used());

        $rows = $fetcher->fetch(ReportKind::Revenue, $env->rest(), new RequestBudget(25), new \DateTimeImmutable(self::NOW), 4);
        static::assertCount(8, $rows);
        static::assertCount(4, $env->requests);
        static::assertSame(['currency' => 'EUR', 'revenue' => 123450, 'orders' => 12, 'customers' => 9], $rows[0]->metrics);
        static::assertSame('7d', $rows[0]->period);
        static::assertSame(['currency' => 'USD', 'revenue' => 1000, 'orders' => 1, 'customers' => 0], $rows[1]->metrics);
        static::assertStringContainsString('connectionId=4', $env->requests[0]['url']);
        static::assertStringContainsString('startDate=2026-12-07', $env->requests[0]['url']);
    }

    /**
     * @return iterable<array{string, ?string}>
     */
    public static function codes(): iterable
    {
        yield ['ac-123', '123'];
        yield ['AC_45_newsletter', '45'];
        yield ['ac7', '7'];
        yield ['ac-summer', null];
        yield ['xac-1', null];
        yield ['', null];
    }

    #[DataProvider('codes')]
    public function testAttributionCodeCarriesTheCampaignId(string $code, ?string $expected): void
    {
        static::assertSame($expected, AttributionReader::campaignId($code, 'ac'));
    }
}
