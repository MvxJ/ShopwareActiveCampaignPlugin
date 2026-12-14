<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Admin;

use Doctrine\DBAL\DriverManager;
use Monolog\Level;
use Monolog\LogRecord;
use Mvx\ActiveCampaign\Admin\Controller\DashboardController;
use Mvx\ActiveCampaign\Admin\Controller\RecordInsightController;
use Mvx\ActiveCampaign\Admin\Controller\ResyncController;
use Mvx\ActiveCampaign\Admin\Controller\SyncStateController;
use Mvx\ActiveCampaign\Api\Exception\AuthenticationException;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Connection\Write\ConnectionTestRunner;
use Mvx\ActiveCampaign\Log\DatabaseLogHandler;
use Mvx\ActiveCampaign\Log\LogPruner;
use Mvx\ActiveCampaign\Log\LogStore;
use Mvx\ActiveCampaign\Migration\Migration1798588800MigrateAclKeys;
use Mvx\ActiveCampaign\Sync\Engine\FailureClassifier;
use Mvx\ActiveCampaign\Sync\Engine\FailureRecorder;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Resync\ConnectionResyncHandler;
use Mvx\ActiveCampaign\Sync\Resync\ConnectionResyncMessage;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\Routing\RouterInterface;

#[CoversClass(DashboardController::class)]
#[CoversClass(SyncStateController::class)]
#[CoversClass(ResyncController::class)]
#[CoversClass(RecordInsightController::class)]
#[CoversClass(DatabaseLogHandler::class)]
final class AdministrationApiTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    /**
     * Entity privileges of the role activecampaign.viewer (acl/index.js).
     */
    private const VIEWER_PRIVILEGES = [
        'activecampaign.viewer',
        'activecampaign_connection:read', 'activecampaign_connection_sales_channel:read', 'activecampaign_field_mapping:read',
        'activecampaign_list_mapping:read', 'activecampaign_tag_rule:read', 'activecampaign_sync_state:read', 'activecampaign_log:read',
        'customer:read', 'order:read', 'product:read', 'newsletter_recipient:read', 'rule:read', 'rule_condition:read',
        'sales_channel:read', 'sales_channel_domain:read', 'language:read', 'customer_group:read', 'system_config:read',
    ];

    /**
     * POST routes that only read (refresh caches from ActiveCampaign or preview) and therefore require a read privilege.
     */
    private const READ_ONLY_POSTS = [
        'api.action.mvx-active-campaign.field-mapping.fields.refresh',
        'api.action.mvx-active-campaign.field-mapping.preview',
        'api.action.mvx-active-campaign.crm.refresh',
        'api.action.mvx-active-campaign.tags.rule-check',
    ];

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL]);
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testDashboardReportsCountsErrorsRateLimitAndQueues(): void
    {
        $customerId = $this->newCustomerId();
        $key = $this->key(SyncEntity::Customer, $customerId, $this->connectionId);
        $this->store()->markFailed($key, 'http_422', 'Invalid field', null, new \DateTimeImmutable());
        $this->logStore()->insert('warning', \Mvx\ActiveCampaign\Log\LogCategory::Api, 'http_429', 'limited', ['account' => $this->host()], null, null, null, new \DateTimeImmutable());

        $body = $this->json('GET', '/api/_action/mvx-active-campaign/dashboard');
        static::assertIsArray($body['connections']);
        $connection = array_values(array_filter($body['connections'], fn ($row): bool => \is_array($row) && $row['id'] === $this->connectionId))[0] ?? null;
        static::assertIsArray($connection);
        static::assertIsArray($connection['types']);
        static::assertIsArray($connection['types']['contact']);
        static::assertSame(1, self::at($connection, 'types', 'contact', 'counts', 'failed'));
        static::assertSame(1, $connection['types']['contact']['givenUp']);
        static::assertIsArray($connection['lastErrors']);
        static::assertSame('http_422', self::at($connection, 'lastErrors', 0, 'code'));
        static::assertSame(['cooldownSeconds' => 0, 'rateLimited24h' => 1], $connection['rateLimit']);
        // in-memory transports cannot count
        static::assertIsArray($body['queues']);
        static::assertNull($body['queues'][QueueName::LIVE]);
        static::assertNull($body['queues'][QueueName::BULK]);
        static::assertArrayHasKey('failed', $body['queues']);
    }

    public function testSyncRecordDetailRetryAndReset(): void
    {
        $customerId = $this->newCustomerId();
        $key = $this->key(SyncEntity::Customer, $customerId, $this->connectionId);
        $this->store()->markFailed($key, 'http_422', 'Invalid field', null, new \DateTimeImmutable());
        $state = $this->store()->find($key);
        static::assertNotNull($state);

        $detail = $this->json('GET', '/api/_action/mvx-active-campaign/sync-state/' . $state->id);
        static::assertSame('Invalid field', $detail['lastError']);
        static::assertIsArray($detail['currentPayload']);
        static::assertIsArray($detail['currentPayload']['payload'], 'the payload is built now');

        $this->resetIndexing();
        $retry = $this->json('POST', '/api/_action/mvx-active-campaign/sync-state/retry', ['ids' => [$state->id]]);
        static::assertSame(1, $retry['requeued']);
        $state = $this->store()->find($key);
        static::assertNotNull($state);
        static::assertSame(SyncStatus::Pending, $state->status);
        static::assertSame(0, $state->attempts);
        static::assertCount(1, $this->syncMessages());

        $this->db()->executeStatement('UPDATE `activecampaign_sync_state` SET `status` = ?, `payload_hash` = ? WHERE `id` = ?', ['synced', 'old', Uuid::fromHexToBytes($state->id)]);
        $reset = $this->json('POST', '/api/_action/mvx-active-campaign/sync-state/reset', ['ids' => [$state->id]]);
        static::assertSame(1, $reset['queued']);
        $state = $this->store()->find($key);
        static::assertNotNull($state);
        static::assertNull($state->payloadHash);
        static::assertSame(SyncStatus::Pending, $state->status);

        $this->json('POST', '/api/_action/mvx-active-campaign/sync-state/retry', ['ids' => ['nope']], 400);
        $this->json('POST', '/api/_action/mvx-active-campaign/sync-state/retry', ['ids' => array_map(static fn (): string => Uuid::randomHex(), range(0, 500))], 400);
    }

    public function testSyncRecordsCanBeFilteredThroughTheAdminApi(): void
    {
        $failed = $this->newCustomerId();
        $retrying = $this->newCustomerId();
        $now = new \DateTimeImmutable();
        $this->store()->markFailed($this->key(SyncEntity::Customer, $failed, $this->connectionId), 'http_422', 'x', null, $now);
        $this->store()->markFailed($this->key(SyncEntity::Customer, $retrying, $this->connectionId), 'http_500', 'y', $now->modify('+1 hour'), $now);

        $body = $this->json('POST', '/api/search/activecampaign-sync-state', [
            'filter' => [
                ['type' => 'equals', 'field' => 'connectionId', 'value' => $this->connectionId],
                ['type' => 'equals', 'field' => 'status', 'value' => 'failed'],
                ['type' => 'equals', 'field' => 'nextAttemptAt', 'value' => null],
                ['type' => 'equals', 'field' => 'lastErrorCode', 'value' => 'http_422'],
            ],
            'associations' => ['customer' => []],
            'total-count-mode' => 1,
        ]);
        static::assertSame(1, $body['total']);
        static::assertIsArray($body['data']);
        static::assertSame($failed, self::at($body, 'data', 0, 'entityId'));
    }

    public function testResyncRunWalksTheChannelAndForceResendsEverything(): void
    {
        $customerIds = [$this->newCustomerId(), $this->newCustomerId()];
        $this->resetIndexing();

        $started = $this->json('POST', '/api/_action/mvx-active-campaign/resync', ['connectionId' => $this->connectionId, 'salesChannelId' => TestDefaults::SALES_CHANNEL, 'types' => ['contact']]);
        static::assertIsArray($started['run']);
        static::assertSame('queued', $started['run']['status']);
        $this->runResync();

        $runs = $this->json('GET', '/api/_action/mvx-active-campaign/resync/' . $this->connectionId);
        static::assertIsArray($runs['runs']);
        static::assertSame('done', self::at($runs, 'runs', 0, 'status'));
        static::assertSame(self::at($runs, 'runs', 0, 'total'), self::at($runs, 'runs', 0, 'processed'));
        static::assertGreaterThanOrEqual(2, self::at($runs, 'runs', 0, 'processed'));
        foreach ($customerIds as $customerId) {
            static::assertNotNull($this->store()->find($this->key(SyncEntity::Customer, $customerId, $this->connectionId)));
        }

        $key = $this->key(SyncEntity::Customer, $customerIds[0], $this->connectionId);
        $this->db()->executeStatement('UPDATE `activecampaign_sync_state` SET `status` = ?, `payload_hash` = `pending_hash`, `pending_hash` = NULL WHERE `connection_id` = ?', ['synced', Uuid::fromHexToBytes($this->connectionId)]);
        $this->resetIndexing();
        $this->json('POST', '/api/_action/mvx-active-campaign/resync', ['connectionId' => $this->connectionId, 'types' => ['contact'], 'force' => true]);
        $this->runResync();
        $state = $this->store()->find($key);
        static::assertNotNull($state);
        static::assertSame(SyncStatus::Pending, $state->status, 'force resends unchanged records');
    }

    public function testAutomaticResyncTriggers(): void
    {
        $repository = $this->repo('activecampaign_connection');
        $context = Context::createDefaultContext();
        $this->db()->executeStatement('DELETE FROM `activecampaign_sync_run`');

        $repository->update([['id' => $this->connectionId, 'active' => false]], $context);
        static::assertSame(0, $this->runCount());
        $repository->update([['id' => $this->connectionId, 'active' => true]], $context);
        static::assertSame(1, $this->runCount('auto'));
        $repository->update([['id' => $this->connectionId, 'moduleToggles' => ['contacts' => true]]], $context);
        static::assertSame(1, $this->runCount('auto'), 'no second run while one is queued');

        $this->db()->executeStatement('UPDATE `activecampaign_sync_run` SET `status` = ?', ['done']);
        $repository->update([['id' => $this->connectionId, 'moduleToggles' => ['contacts' => true, 'deepData' => true]]], $context);
        static::assertSame(2, $this->runCount('auto'), 'module switched on');

        $this->db()->executeStatement('UPDATE `activecampaign_sync_run` SET `status` = ?', ['done']);
        $otherChannel = $this->salesChannelIds(2)[1] === TestDefaults::SALES_CHANNEL ? $this->salesChannelIds(2)[0] : $this->salesChannelIds(2)[1];
        $this->repo('activecampaign_connection_sales_channel')->create([['connectionId' => $this->connectionId, 'salesChannelId' => $otherChannel]], $context);
        static::assertSame(1, self::number($this->db()->fetchOne('SELECT COUNT(*) FROM `activecampaign_sync_run` WHERE `sales_channel_id` = ?', [Uuid::fromHexToBytes($otherChannel)])), 'sales channel assigned');

        $this->db()->executeStatement('UPDATE `activecampaign_sync_run` SET `status` = ?', ['done']);
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `status` = ? WHERE `id` = ?', ['invalid_credentials', Uuid::fromHexToBytes($this->connectionId)]);
        $runner = static::getContainer()->get(ConnectionTestRunner::class);
        static::assertInstanceOf(ConnectionTestRunner::class, $runner);
        static::assertTrue($runner->test($this->connectionId, null, null)->successful);
        static::assertSame(4, $this->runCount('auto'), 'credentials work again');
    }

    public function testRejectedApiKeyMarksTheConnectionInvalidOnce(): void
    {
        $recorder = static::getContainer()->get(FailureRecorder::class);
        static::assertInstanceOf(FailureRecorder::class, $recorder);
        $classifier = new FailureClassifier();

        foreach ([401, 403] as $status) {
            $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `status` = ? WHERE `id` = ?', ['ok', Uuid::fromHexToBytes($this->connectionId)]);
            $failure = $classifier->classify(new AuthenticationException('Forbidden', $status));
            $recorder->failed($this->key(SyncEntity::Customer, $this->newCustomerId(), $this->connectionId), null, $failure, new \DateTimeImmutable());
            $recorder->failed($this->key(SyncEntity::Customer, $this->newCustomerId(), $this->connectionId), null, $failure, new \DateTimeImmutable());

            static::assertSame('invalid_credentials', $this->connectionRow($this->connectionId)['status']);
        }
        static::assertSame(2, self::number($this->db()->fetchOne(
            'SELECT COUNT(*) FROM `activecampaign_log` WHERE `connection_id` = ? AND `category` = ? AND `code` = ?',
            [Uuid::fromHexToBytes($this->connectionId), 'auth', 'invalid_credentials'],
        )), 'logged once per status change');
    }

    public function testLogHandlerStoresRedactedWarningsAndAuditsAndIsPruned(): void
    {
        $logger = static::getContainer()->get('monolog.logger.activecampaign');
        static::assertInstanceOf(LoggerInterface::class, $logger);
        $marker = Uuid::randomHex();

        $logger->warning('Request failed ' . $marker, ['status' => 500, 'request' => ['email' => 'secret@example.com'], 'connectionId' => $this->connectionId]);
        $logger->info('Plain info ' . $marker);
        $logger->info('Audited ' . $marker, ['audit' => true, 'category' => 'admin', 'code' => 'sync_now']);

        $rows = $this->db()->fetchAllAssociative('SELECT `level`, `category`, `code`, `context` FROM `activecampaign_log` WHERE `message` LIKE ? ORDER BY `created_at`, `level` DESC', ['%' . $marker]);
        static::assertCount(2, $rows);
        static::assertSame(['warning', 'api', 'http_500'], [$rows[0]['level'], $rows[0]['category'], $rows[0]['code']]);
        static::assertStringNotContainsString('secret@example.com', self::text($rows[0]['context']));
        static::assertSame(['info', 'admin', 'sync_now'], [$rows[1]['level'], $rows[1]['category'], $rows[1]['code']]);

        $this->logStore()->insert('error', \Mvx\ActiveCampaign\Log\LogCategory::Sync, null, 'old ' . $marker, [], null, null, null, new \DateTimeImmutable('-40 days'));
        $pruner = static::getContainer()->get(LogPruner::class);
        static::assertInstanceOf(LogPruner::class, $pruner);
        static::assertGreaterThanOrEqual(1, $pruner->run(new \DateTimeImmutable()));
        static::assertSame(2, self::number($this->db()->fetchOne('SELECT COUNT(*) FROM `activecampaign_log` WHERE `message` LIKE ?', ['%' . $marker])));

        // a broken database never breaks the caller
        $broken = new DatabaseLogHandler(new LogStore(DriverManager::getConnection(['driver' => 'pdo_mysql', 'host' => '127.0.0.1', 'port' => 1, 'dbname' => 'none'])), new Redactor());
        static::assertFalse($broken->handle(new LogRecord(new \DateTimeImmutable(), 'activecampaign', Level::Error, 'x')));
    }

    public function testCustomerDataIsReadLiveWithErrorFallbackAndSyncNow(): void
    {
        $customerId = $this->newCustomerId();
        $email = 'ac-' . $customerId . '@example.com';
        $this->activeCampaign->override('GET', 'contacts', FakeActiveCampaign::json(['contacts' => [['id' => '77', 'email' => $email, 'firstName' => 'Max']]]));
        $this->activeCampaign->override('GET', 'contacts/77/contactTags', FakeActiveCampaign::json(['contactTags' => []]));
        $this->activeCampaign->override('GET', 'contacts/77/contactLists', FakeActiveCampaign::json(['contactLists' => [['list' => '3', 'status' => '1']]]));
        $this->activeCampaign->override('GET', 'contacts/77/contactAutomations', FakeActiveCampaign::json(['contactAutomations' => []]));
        $this->activeCampaign->override('GET', 'contacts/77/scoreValues', FakeActiveCampaign::json(['scoreValues' => [['score' => '1', 'scoreValue' => '42']]]));
        $this->activeCampaign->override('GET', 'activities', FakeActiveCampaign::json(['activities' => []]));

        $body = $this->json('GET', '/api/_action/mvx-active-campaign/customer/' . $customerId);
        static::assertIsArray($body['contact']);
        static::assertSame('77', $body['contact']['id']);
        static::assertStringEndsWith('.activehosted.com/app/contacts/77', self::text(self::at($body, 'contact', 'url')));
        static::assertSame([['id' => '3', 'name' => null, 'status' => 'active']], $body['lists']);
        static::assertSame('42', self::at($body, 'scores', 0, 'value'));
        static::assertFalse($body['cached']);
        static::assertTrue($this->json('GET', '/api/_action/mvx-active-campaign/customer/' . $customerId)['cached']);

        $sync = $this->json('POST', '/api/_action/mvx-active-campaign/customer/' . $customerId . '/sync');
        static::assertGreaterThanOrEqual(1, $sync['queued']);

        $this->activeCampaign->override('GET', 'contacts', FakeActiveCampaign::json(['message' => 'down'], 503));
        $failing = $this->json('GET', '/api/_action/mvx-active-campaign/customer/' . $customerId);
        static::assertNull($failing['contact']);
        static::assertSame('http_503', $failing['error']);
        static::assertIsArray($failing['states']);

        $orderId = $this->newOrderId();
        $order = $this->json('GET', '/api/_action/mvx-active-campaign/order/' . $orderId);
        static::assertArrayHasKey('states', $order);
        $this->json('GET', '/api/_action/mvx-active-campaign/customer/' . Uuid::randomHex(), [], 404);
    }

    public function testViewerGetsForbiddenOnEveryWriteRoute(): void
    {
        $router = static::getContainer()->get('router');
        static::assertInstanceOf(RouterInterface::class, $router);

        $checked = 0;
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/api/_action/mvx-active-campaign/')
                || array_intersect($route->getMethods(), ['POST', 'PUT', 'PATCH', 'DELETE']) === []
                || \in_array($name, self::READ_ONLY_POSTS, true)) {
                continue;
            }

            $path = (string) preg_replace_callback('/\{(\w+)\}/', static function (array $match) use ($route): string {
                $requirement = $route->getRequirement($match[1]) ?? '[^/]+';
                foreach ([Uuid::randomHex(), '1', explode('|', $requirement)[0]] as $candidate) {
                    if (preg_match('#^(?:' . $requirement . ')$#', $candidate) === 1) {
                        return $candidate;
                    }
                }

                return Uuid::randomHex();
            }, $route->getPath());
            $method = array_values(array_intersect($route->getMethods(), ['POST', 'PUT', 'PATCH', 'DELETE']))[0];

            $browser = $this->getBrowser(true, [], self::VIEWER_PRIVILEGES);
            $browser->request($method, $path, [], [], [], '{}');
            static::assertSame(403, $browser->getResponse()->getStatusCode(), $name . ' ' . $method . ' ' . $path . ': ' . $browser->getResponse()->getContent());
            ++$checked;
        }

        static::assertGreaterThan(20, $checked);

        // and the viewer can read
        $browser = $this->getBrowser(true, [], self::VIEWER_PRIVILEGES);
        $browser->request('GET', '/api/_action/mvx-active-campaign/dashboard');
        static::assertSame(200, $browser->getResponse()->getStatusCode());
    }

    public function testAclKeyMigrationIsIdempotent(): void
    {
        $id = Uuid::randomBytes();
        $this->db()->insert('acl_role', [
            'id' => $id,
            'name' => 'AC ' . Uuid::randomHex(),
            'privileges' => json_encode(['mvx_active_campaign.viewer', 'mvx_active_campaign_connection.viewer', 'mvx_active_campaign_connection.editor', 'activecampaign_connection:read', 'product.viewer'], \JSON_THROW_ON_ERROR),
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.v'),
        ]);

        $migration = new Migration1798588800MigrateAclKeys();
        $migration->update($this->db());
        $first = $this->db()->fetchOne('SELECT `privileges` FROM `acl_role` WHERE `id` = ?', [$id]);
        $migration->update($this->db());
        $second = $this->db()->fetchOne('SELECT `privileges` FROM `acl_role` WHERE `id` = ?', [$id]);

        static::assertSame($first, $second);
        static::assertSame(
            ['activecampaign.viewer', 'activecampaign.editor', 'activecampaign_connection:read', 'product.viewer', 'activecampaign_log:read'],
            json_decode(self::text($first), true),
        );
    }

    private function runResync(): void
    {
        $handler = static::getContainer()->get(ConnectionResyncHandler::class);
        static::assertInstanceOf(ConnectionResyncHandler::class, $handler);
        for ($i = 0; $i < 20; ++$i) {
            $messages = array_values(array_filter(
                array_map(static fn ($envelope): object => $envelope->getMessage(), $this->memoryTransport(QueueName::BULK)->getSent()),
                static fn (object $message): bool => $message instanceof ConnectionResyncMessage,
            ));
            $this->memoryTransport(QueueName::BULK)->reset();
            if ($messages === []) {
                return;
            }
            foreach ($messages as $message) {
                static::assertInstanceOf(ConnectionResyncMessage::class, $message);
                $handler($message);
            }
        }
    }

    private function runCount(?string $trigger = null): int
    {
        return self::number($this->db()->fetchOne(
            'SELECT COUNT(*) FROM `activecampaign_sync_run` WHERE `connection_id` = ?' . ($trigger === null ? '' : ' AND `trigger` = ?'),
            array_values(array_filter([Uuid::fromHexToBytes($this->connectionId), $trigger])),
        ));
    }

    private function host(): string
    {
        return self::text(parse_url(self::text($this->connectionRow($this->connectionId)['api_url']), \PHP_URL_HOST));
    }

    private function logStore(): LogStore
    {
        $store = static::getContainer()->get(LogStore::class);
        static::assertInstanceOf(LogStore::class, $store);

        return $store;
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

    private static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
