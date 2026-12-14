<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Report;

use Mvx\ActiveCampaign\Admin\Controller\ReportController;
use Mvx\ActiveCampaign\Api\BaseUrl;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Report\AttributionReader;
use Mvx\ActiveCampaign\Report\RefreshReportHandler;
use Mvx\ActiveCampaign\Report\RefreshReportMessage;
use Mvx\ActiveCampaign\Report\ReportKind;
use Mvx\ActiveCampaign\Report\ReportOverview;
use Mvx\ActiveCampaign\Report\ReportRefresher;
use Mvx\ActiveCampaign\Report\ReportRow;
use Mvx\ActiveCampaign\Report\ReportSnapshotStore;
use Mvx\ActiveCampaign\Report\ReportSnapshotTaskHandler;
use Mvx\ActiveCampaign\Report\RequestBudget;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;

#[CoversClass(ReportController::class)]
#[CoversClass(ReportOverview::class)]
#[CoversClass(ReportRefresher::class)]
#[CoversClass(RefreshReportHandler::class)]
#[CoversClass(AttributionReader::class)]
#[CoversClass(ReportSnapshotStore::class)]
final class ReportApiTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    private const BASE = '/api/_action/mvx-active-campaign/report/';

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL]);
        $this->memoryTransport(QueueName::BULK)->reset();
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testReportRoutesReadTheSnapshotWithoutCallingActiveCampaign(): void
    {
        $now = new \DateTimeImmutable();
        $store = $this->snapshotStore();
        $store->replace($this->connectionId, ReportKind::Campaign, [
            new ReportRow('7', 'December', ['sent' => 100, 'uniqueOpens' => 40], '5', $now->modify('-3 days')),
            new ReportRow('6', 'Spring', ['sent' => 50], '5', $now->modify('-200 days')),
        ], $now);
        $store->replace($this->connectionId, ReportKind::Automation, [new ReportRow('12', 'Welcome', ['entered' => 9, 'exited' => 4], '1')], $now);
        $store->replace($this->connectionId, ReportKind::Goal, [new ReportRow('3', 'Purchase', ['completed' => 2, 'entered' => 8], null, null, '', '12')], $now);
        $store->replace($this->connectionId, ReportKind::Revenue, [new ReportRow('EUR', null, ['currency' => 'EUR', 'revenue' => 123450, 'orders' => 3, 'customers' => 2], null, null, '30d')], $now);

        $campaigns = $this->json('GET', self::BASE . $this->connectionId . '/campaign');
        static::assertSame(['7'], array_column(self::list($campaigns['data']), 'id'), 'only campaigns sent in the last 30 days');
        static::assertSame(40, self::list($campaigns['data'])[0]['uniqueOpens']);
        $all = $this->json('GET', self::BASE . $this->connectionId . '/campaign?from=' . $now->modify('-365 days')->format('Y-m-d') . '&to=' . $now->format('Y-m-d'));
        static::assertCount(2, self::list($all['data']));
        $goals = $this->json('GET', self::BASE . $this->connectionId . '/goal');
        static::assertSame('Welcome', self::list($goals['data'])[0]['parentName']);
        static::assertCount(1, self::list($this->json('GET', self::BASE . $this->connectionId . '/automation')['data']));
        static::assertSame([], $this->json('GET', self::BASE . $this->connectionId . '/conversion')['data']);
        $summary = $this->json('GET', self::BASE . $this->connectionId . '/summary');
        static::assertSame('ok', self::at($summary, 'states', 'campaign', 'status'));
        static::assertSame('ac', $summary['prefix']);
        $ecommerce = $this->json('GET', self::BASE . $this->connectionId . '/ecommerce');
        static::assertSame(123450, self::at($ecommerce, 'acRevenue', '30d', 0, 'revenue'));
        $widget = $this->json('GET', self::BASE . 'widget');
        $connection = array_values(array_filter(self::list($widget['connections']), fn (array $row): bool => $row['id'] === $this->connectionId))[0];
        static::assertSame(123450, self::at($connection, 'acRevenue', 'totals', 0, 'revenue'));

        $this->json('GET', self::BASE . $this->connectionId . '/campaign?from=2026-13-01', [], 400);
        $this->json('GET', self::BASE . Uuid::randomHex() . '/summary', [], 404);

        static::assertSame([], $this->activeCampaign->requests, 'report routes never call ActiveCampaign');
        static::assertSame([], $this->memoryTransport(QueueName::BULK)->getSent());
    }

    public function testRefreshQueuesOneBulkMessageAndIsDebounced(): void
    {
        static::assertTrue($this->json('POST', self::BASE . $this->connectionId . '/refresh')['queued']);
        static::assertFalse($this->json('POST', self::BASE . $this->connectionId . '/refresh')['queued'], 'a queued refresh is not queued twice');

        $sent = $this->memoryTransport(QueueName::BULK)->getSent();
        static::assertCount(1, $sent);
        static::assertInstanceOf(RefreshReportMessage::class, $sent[0]->getMessage());
        static::assertSame([], $this->activeCampaign->requests);

        $this->memoryTransport(QueueName::BULK)->reset();
        $task = static::getContainer()->get(ReportSnapshotTaskHandler::class);
        static::assertInstanceOf(ReportSnapshotTaskHandler::class, $task);
        $task->run();
        $messages = array_map(static fn ($envelope): object => $envelope->getMessage(), $this->memoryTransport(QueueName::BULK)->getSent());
        static::assertContainsEquals(new RefreshReportMessage($this->connectionId), $messages);
        static::assertSame([], $this->memoryTransport(QueueName::LIVE)->getSent());
    }

    public function testRefreshStaysWithinTheRequestCapAndMarksUnavailableKinds(): void
    {
        $this->activeCampaign
            ->override('GET', 'campaigns', FakeActiveCampaign::json(['campaigns' => [['id' => '7', 'name' => 'December', 'sdate' => (new \DateTimeImmutable('-2 days'))->format(\DATE_ATOM), 'send_amt' => '10']], 'meta' => ['total' => '1']]))
            ->override('GET', 'automations', FakeActiveCampaign::json(['automations' => [['id' => '12', 'name' => 'Welcome', 'entered' => '3', 'exited' => '1']], 'meta' => ['total' => '1']]))
            ->override('GET', 'goals', FakeActiveCampaign::json(['goals' => [], 'meta' => ['total' => '0']]))
            ->override('GET', 'conversions', FakeActiveCampaign::json(['message' => 'Not found'], 404));
        $refresher = static::getContainer()->get(ReportRefresher::class);
        static::assertInstanceOf(ReportRefresher::class, $refresher);
        $clients = static::getContainer()->get(ConnectionClientProvider::class);
        static::assertInstanceOf(ConnectionClientProvider::class, $clients);
        $client = $clients->forConnection($this->connectionId);

        $result = $refresher->refresh($this->connectionId, $client, new RequestBudget(2), 5, new \DateTimeImmutable());
        static::assertCount(2, $this->activeCampaign->requests);
        static::assertSame(['campaign' => 'ok', 'automation' => 'ok', 'goal' => 'skipped', 'conversion' => 'skipped', 'revenue' => 'skipped'], $result);

        $this->activeCampaign->requests = [];
        $this->activeCampaign->override('GET', 'ai/ecom/revenueSummary', FakeActiveCampaign::json(['message' => 'Forbidden'], 403));
        $result = $refresher->refresh($this->connectionId, $client, new RequestBudget(25), 5, new \DateTimeImmutable());
        static::assertSame(['campaign' => 'ok', 'automation' => 'ok', 'goal' => 'ok', 'conversion' => 'unavailable', 'revenue' => 'unavailable'], $result);
        static::assertCount(5, $this->activeCampaign->requests, 'revenue stops at the first refused period');
        $states = $this->snapshotStore()->states($this->connectionId);
        static::assertSame('http_404', $states['conversion']['message']);
        static::assertSame('http_403', $states['revenue']['message']);

        $result = $refresher->refresh($this->connectionId, $client, new RequestBudget(25), null, new \DateTimeImmutable());
        static::assertSame('unavailable', $result['revenue']);
        static::assertSame('no_deep_data_connection', $this->snapshotStore()->states($this->connectionId)['revenue']['message']);
    }

    public function testHandlerSkipsTheRunDuringA429Cooldown(): void
    {
        $cooldowns = static::getContainer()->get(CooldownRegistry::class);
        static::assertInstanceOf(CooldownRegistry::class, $cooldowns);
        $apiUrl = self::text($this->connectionRow($this->connectionId)['api_url']);
        $cooldowns->pause(BaseUrl::fromString($apiUrl)->accountKey(), 60);

        $handler = static::getContainer()->get(RefreshReportHandler::class);
        static::assertInstanceOf(RefreshReportHandler::class, $handler);
        $handler(new RefreshReportMessage($this->connectionId));

        static::assertSame([], $this->activeCampaign->requests);
        $run = $this->snapshotStore()->states($this->connectionId)[ReportSnapshotStore::RUN];
        static::assertSame(['skipped', 'cooldown'], [$run['status'], $run['message']]);
    }

    public function testAttributionCountsOrdersByCampaignCode(): void
    {
        $today = new \DateTimeImmutable('today');
        $this->order('ac-7', 100.0, 1.0);
        $this->order('AC-7_mail', 50.0, 2.0); // 25 in the default currency
        $this->order('ac-8', 30.0, 1.0);
        $this->order('ac-7', 999.0, 1.0, 'cancelled');
        $this->order('google', 70.0, 1.0);
        $this->order('ac-7', 80.0, 1.0, null, '-60 days');

        $summary = $this->overview()->ecommerce($this->connectionId, $today->modify('-29 days'), $today);
        $attributed = $summary['attributed'];
        static::assertIsArray($attributed);
        static::assertSame(155.0, $attributed['revenue']);
        static::assertSame(3, $attributed['orders']);
        static::assertSame([['id' => '7', 'name' => null, 'revenue' => 125.0, 'orders' => 2], ['id' => '8', 'name' => null, 'revenue' => 30.0, 'orders' => 1]], $attributed['campaigns']);
        static::assertIsArray($summary['topProducts']);

        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set('MvxActiveCampaign.config.reportAttributionPrefix', 'shop-');
        static::assertSame(0, self::at($this->overview()->ecommerce($this->connectionId, $today->modify('-29 days'), $today), 'attributed', 'orders'));
        $config->delete('MvxActiveCampaign.config.reportAttributionPrefix');

        $widget = $this->overview()->widget(new \DateTimeImmutable());
        $connection = array_values(array_filter($widget['connections'], fn (array $row): bool => $row['id'] === $this->connectionId))[0];
        static::assertSame(155.0, self::at($connection, 'attributed', 'revenue'));
    }

    public function testReportRoutesRespectTheAcl(): void
    {
        $viewer = ['activecampaign.viewer', 'activecampaign_connection:read', 'order:read'];
        $withoutOrders = ['activecampaign.viewer', 'activecampaign_connection:read'];
        $current = null;

        foreach ([
            [$viewer, 'GET', 'summary', 200],
            [$viewer, 'GET', 'ecommerce', 200],
            [$viewer, 'GET', 'widget', 200],
            [$viewer, 'POST', 'refresh', 403],
            [$withoutOrders, 'GET', 'campaign', 200],
            [$withoutOrders, 'GET', 'ecommerce', 403],
            [$withoutOrders, 'GET', 'widget', 403],
            [['order:read'], 'GET', 'summary', 403],
            [['order:read'], 'GET', 'goal', 403],
        ] as [$privileges, $method, $route, $status]) {
            // one user per privilege set (the test user e-mail is derived from the privileges)
            if ($privileges !== $current) {
                $this->resetBrowser();
                $current = $privileges;
            }
            $browser = $this->getBrowser(true, [], $privileges);
            $browser->request($method, self::BASE . ($route === 'widget' ? 'widget' : $this->connectionId . '/' . $route), [], [], [], '{}');
            static::assertSame($status, $browser->getResponse()->getStatusCode(), $method . ' ' . $route . ' with ' . implode(',', $privileges));
        }
    }

    private function order(string $campaignCode, float $total, float $currencyFactor, ?string $state = null, string $date = '-1 day'): string
    {
        $id = Uuid::randomHex();
        $context = Context::createDefaultContext();
        $data = $this->getOrderData($id, $context);
        $data[0]['deepLinkCode'] = Uuid::randomHex();
        $this->repo('order')->create($data, $context);
        $this->db()->executeStatement(
            'UPDATE `order` SET `campaign_code` = ?, `currency_factor` = ?, `price` = JSON_SET(`price`, \'$.totalPrice\', ?), `order_date_time` = ? WHERE `id` = ?',
            [$campaignCode, $currencyFactor, $total, (new \DateTimeImmutable($date))->format('Y-m-d H:i:s.v'), Uuid::fromHexToBytes($id)],
        );
        if ($state !== null) {
            $this->db()->executeStatement(
                'UPDATE `order` SET `state_id` = (SELECT s.`id` FROM `state_machine_state` s INNER JOIN `state_machine` m ON m.`id` = s.`state_machine_id`
                    WHERE m.`technical_name` = \'order.state\' AND s.`technical_name` = ?) WHERE `id` = ?',
                [$state, Uuid::fromHexToBytes($id)],
            );
        }

        return $id;
    }

    private function snapshotStore(): ReportSnapshotStore
    {
        $store = static::getContainer()->get(ReportSnapshotStore::class);
        static::assertInstanceOf(ReportSnapshotStore::class, $store);

        return $store;
    }

    private function overview(): ReportOverview
    {
        $overview = static::getContainer()->get(ReportOverview::class);
        static::assertInstanceOf(ReportOverview::class, $overview);

        return $overview;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function json(string $method, string $path, array $body = [], int $expected = 200): array
    {
        $browser = $this->getBrowser();
        $browser->request($method, $path, [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body === [] ? '' : json_encode($body, \JSON_THROW_ON_ERROR));
        $content = (string) $browser->getResponse()->getContent();
        static::assertSame($expected, $browser->getResponse()->getStatusCode(), $content);
        $decoded = json_decode($content === '' ? '{}' : $content, true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function list(mixed $value): array
    {
        static::assertIsArray($value);

        /** @var list<array<string, mixed>> $value */
        return $value;
    }

    private static function at(mixed $data, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            if (!\is_array($data) || !\array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
