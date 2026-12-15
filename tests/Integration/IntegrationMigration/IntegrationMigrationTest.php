<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\IntegrationMigration;

use Mvx\ActiveCampaign\Admin\Controller\MigrationController;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Command\MigrationApplyCommand;
use Mvx\ActiveCampaign\Command\MigrationDetectCommand;
use Mvx\ActiveCampaign\Command\MigrationDryRunCommand;
use Mvx\ActiveCampaign\Command\MigrationReportCommand;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\Removal\ConnectionRemover;
use Mvx\ActiveCampaign\Connection\Removal\DeepDataConnectionCleanup;
use Mvx\ActiveCampaign\Ecom\Delete\EcomDeleteReaction;
use Mvx\ActiveCampaign\Ecom\Order\EcomOrderBuilder;
use Mvx\ActiveCampaign\Ecom\Order\EcomOrderWriter;
use Mvx\ActiveCampaign\IntegrationMigration\Detect\IntegrationDetector;
use Mvx\ActiveCampaign\IntegrationMigration\Export\MigrationReportExporter;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationException;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationManager;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItem;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationMode;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRun;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRunStore;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationStatus;
use Mvx\ActiveCampaign\IntegrationMigration\Step\ApplyStep;
use Mvx\ActiveCampaign\IntegrationMigration\Step\DryRunStep;
use Mvx\ActiveCampaign\IntegrationMigration\Step\MigrationStepHandler;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Resync\ConnectionResyncHandler;
use Mvx\ActiveCampaign\Sync\Resync\ConnectionResyncMessage;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Ecom\EcomTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Acceptance criteria of the migration from another integration against a fake ActiveCampaign that
 * holds the data of Mothership: detection, dry run report (counts, CSV, JSON), apply only after a
 * fresh dry run, resumable pages, a full sync after the apply that only updates (no new contacts or
 * orders), parallel mode skipping old orders, kept fields fed by the plugin, no DELETE request and
 * an adopted DeepData connection that is never deleted.
 */
#[CoversClass(IntegrationDetector::class)]
#[CoversClass(MigrationManager::class)]
#[CoversClass(DryRunStep::class)]
#[CoversClass(ApplyStep::class)]
#[CoversClass(MigrationStepHandler::class)]
#[CoversClass(MigrationReportExporter::class)]
#[CoversClass(MigrationDetectCommand::class)]
#[CoversClass(MigrationDryRunCommand::class)]
#[CoversClass(MigrationApplyCommand::class)]
#[CoversClass(MigrationReportCommand::class)]
#[CoversClass(MigrationController::class)]
#[CoversClass(SyncStateStore::class)]
#[CoversClass(EcomOrderWriter::class)]
#[CoversClass(EcomOrderBuilder::class)]
#[CoversClass(EcomDeleteReaction::class)]
#[CoversClass(DeepDataConnectionCleanup::class)]
final class IntegrationMigrationTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use EcomTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    private const LIST_ID = 7;

    /** @var array{connection: int, customers: array<string, int>, orders: array<string, int>, contacts: array<string, int>, fields: array<string, int>} */
    private array $seed;

    /** @var array<string, array{orderId: string, customerId: string, email: string, deepLinkCode: string}> order number => order */
    private array $orders = [];

    protected function setUp(): void
    {
        $this->setUpEcom();
        $this->setConnectionColumn('default_list_id', (string) self::LIST_ID);
        $this->setConnectionColumn('sync_guests', 1);

        $product = $this->newCatalogProduct('mig-' . substr(Uuid::randomHex(), 0, 8));
        $suffix = substr(Uuid::randomHex(), 0, 6);
        foreach (['MS-' . $suffix . '-1', 'MS-' . $suffix . '-2', 'MS-' . $suffix . '-3', 'MS-' . $suffix . '-4', 'NEW-' . $suffix] as $number) {
            $order = $this->placeOrder([$product], ['orderNumber' => $number]);
            // unique addresses (the fixture derives them from time based ids)
            $order['email'] = strtolower($number) . '@example.com';
            $this->db()->executeStatement('UPDATE `customer` SET `email` = ? WHERE `id` = ?', [$order['email'], Uuid::fromHexToBytes($order['customerId'])]);
            $this->db()->executeStatement('UPDATE `order_customer` SET `email` = ? WHERE `order_id` = ?', [$order['email'], Uuid::fromHexToBytes($order['orderId'])]);
            $this->orders[$number] = $order;
        }
        $numbers = array_keys($this->orders);
        $known = [];
        foreach (\array_slice($numbers, 0, 3) as $number) {
            $known[$number] = $this->orders[$number]['email'];
        }
        // the fourth order belongs to someone else in ActiveCampaign (conflict), one only exists there
        $known[$numbers[3]] = 'someone-else@example.com';
        $known['MS-OLD-' . $suffix] = 'old-buyer@example.com';

        $this->newRecipient('unsubscribed-' . $suffix . '@example.com');
        $this->seed = $this->activeCampaign->seedOtherIntegration($known, ['unsubscribed-' . $suffix . '@example.com', 'ac-only-' . $suffix . '@example.com'], 'unsubscribed-' . $suffix . '@example.com', self::LIST_ID);
        $this->activeCampaign->requests = [];
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testDetectionFindsTheOtherIntegrationWithoutWriting(): void
    {
        $detected = $this->manager()->detect($this->connectionId);

        static::assertIsArray($detected['connections']);
        static::assertCount(1, $detected['connections']);
        static::assertSame($this->seed['connection'], $detected['suggestedConnectionId']);
        $candidate = $detected['connections'][0];
        static::assertIsArray($candidate);
        static::assertSame(['id' => $this->seed['connection'], 'integration' => 'mothership', 'orders' => 5, 'customers' => 5], array_intersect_key($candidate, ['id' => 1, 'integration' => 1, 'orders' => 1, 'customers' => 1]));
        static::assertSame(7, $detected['contacts']);
        $sources = array_column(\is_array($detected['fields']) ? $detected['fields'] : [], 'source', 'perstag');
        static::assertSame(['MS_LAST_ORDER_DATE' => 'aggregate.lastOrderDate', 'MS_TOTAL_SPENT' => 'aggregate.lifetimeValue', 'MS_ABANDONED_CART_PRODUCT' => null], $sources);
        static::assertSame([], $this->writes(), 'detection only reads');
    }

    public function testDryRunReportsMatchedNewAndConflictsAndExportsThem(): void
    {
        $run = $this->dryRun(MigrationMode::Adopt);

        static::assertSame(MigrationStatus::Reviewed, $run->status);
        static::assertSame(['ac_only' => 1, 'conflict' => 1, 'matched' => 3, 'new' => 1], $this->report($run, MigrationItem::KIND_ORDER));
        // contacts: 3 buyers and the subscribed recipient, conflict: unsubscribed in ActiveCampaign, new: the two buyers ActiveCampaign does not know
        static::assertSame(['ac_only' => 3, 'conflict' => 1, 'matched' => 3, 'new' => 2], $this->report($run, MigrationItem::KIND_CONTACT));
        static::assertEquals(['matched' => 6, 'new' => 3, 'conflict' => 2, 'ac_only' => 4], $run->counts['totals']);
        static::assertSame([], $this->writes(), 'a dry run only reads');

        $browser = $this->getBrowser();
        $browser->request('GET', '/api/_action/mvx-active-campaign/migration/' . $this->connectionId . '/runs/' . $run->id . '/export.csv');
        static::assertSame(200, $browser->getResponse()->getStatusCode());
        $csv = (string) $browser->getInternalResponse()->getContent();
        static::assertStringStartsWith('"kind","outcome","email","order_number"', $csv);
        static::assertStringContainsString('"order","conflict","someone-else@example.com"', $csv);
        static::assertSame(1 + 3 + 1 + 1 + 3 + 1 + 3 + 5 + 3, substr_count($csv, "\r\n"), 'header and one line per report line');

        $browser->request('GET', '/api/_action/mvx-active-campaign/migration/' . $this->connectionId . '/runs/' . $run->id . '/export.json');
        $json = json_decode((string) $browser->getInternalResponse()->getContent(), true);
        static::assertIsArray($json);
        static::assertIsArray($json['run'] ?? null);
        static::assertSame($run->id, $json['run']['id'] ?? null);
        static::assertIsArray($json['items'] ?? null);
        static::assertCount(3 + 1 + 1 + 3 + 1 + 3 + 5 + 3, $json['items']);
    }

    public function testApplyNeedsAFreshFinishedDryRun(): void
    {
        $run = $this->runs()->create($this->connectionId, MigrationMode::Adopt, $this->seed['connection'], [], [], new \DateTimeImmutable());
        try {
            $this->manager()->apply($this->connectionId, $run->id);
            static::fail('a running dry run was applied');
        } catch (MigrationException $error) {
            static::assertSame('dry_run_required', $error->errorCode);
        }
        $this->runAll($run->id);

        $this->db()->executeStatement('UPDATE `activecampaign_migration_run` SET `reviewed_at` = ? WHERE `id` = ?', [self::utc('-25 hours'), Uuid::fromHexToBytes($run->id)]);
        try {
            $this->manager()->apply($this->connectionId, $run->id);
            static::fail('a stale dry run was applied');
        } catch (MigrationException $error) {
            static::assertSame('dry_run_required', $error->errorCode);
        }

        $browser = $this->getBrowser();
        $browser->request('POST', '/api/_action/mvx-active-campaign/migration/' . $this->connectionId . '/runs/' . $run->id . '/apply', [], [], [], '{"confirm": true}');
        static::assertSame(400, $browser->getResponse()->getStatusCode());
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `connection_id` = ? AND `remote_id` IS NOT NULL', [Uuid::fromHexToBytes($this->connectionId)]));
    }

    public function testDryRunContinuesAfterAnInterruptedPage(): void
    {
        for ($i = 0; $i < 150; ++$i) {
            $this->activeCampaign->addContact('bulk-' . $i . '-' . substr(Uuid::randomHex(), 0, 4) . '@example.com');
        }
        $run = $this->manager()->startDryRun($this->connectionId, MigrationMode::Adopt, $this->seed['connection']);
        $handler = $this->service(MigrationStepHandler::class);
        static::assertTrue($handler->step($run->id));
        $afterFirstPage = $this->runs()->find($run->id);
        static::assertInstanceOf(MigrationRun::class, $afterFirstPage);
        static::assertSame(100, $this->lines($run->id), 'the first page is saved');
        static::assertIsInt($afterFirstPage->cursor['lastId'] ?? null, 'with its position');

        // a worker dies after writing the second page but before saving the position
        $this->service(DryRunStep::class)->run($afterFirstPage, $this->clientFor(), new \DateTimeImmutable());
        static::assertSame($afterFirstPage->cursor, $this->runs()->find($run->id)?->cursor, 'the position was not saved');

        $this->manager()->resume($this->connectionId, $run->id);
        $done = $this->runAll($run->id);
        static::assertSame(MigrationStatus::Reviewed, $done->status);
        static::assertSame(['ac_only' => 153, 'conflict' => 1, 'matched' => 3, 'new' => 2], $this->report($done, MigrationItem::KIND_CONTACT), 'the repeated page counts once');
    }

    public function testAdoptThenFullSyncOnlyUpdatesTheOldOrders(): void
    {
        $run = $this->dryRun(MigrationMode::Adopt);
        $ordersBefore = \count($this->activeCampaign->ecomOrders);
        $customersBefore = \count($this->activeCampaign->ecomCustomers);
        $this->apply($run);

        $row = $this->connectionRow($this->connectionId);
        static::assertSame((string) $this->seed['connection'], $row['deep_data_connection_id']);
        static::assertEquals(1, $row['deep_data_adopted']);
        $numbers = array_keys($this->orders);
        $state = $this->state(SyncEntity::Order, $this->orders[$numbers[0]]['orderId'], RemoteType::EcomOrder);
        static::assertSame((string) $this->seed['orders'][$numbers[0]], $state?->remoteId);
        static::assertTrue($state->remoteRefs['legacy'] ?? null);

        $this->runFullSync();

        $calls = $this->calls();
        static::assertCount(2, array_filter($calls, static fn (string $call): bool => $call === 'POST ecomOrders'), 'only the new and the conflicting order are created: ' . implode(', ', $calls));
        foreach (\array_slice($numbers, 0, 3) as $number) {
            static::assertContains('PUT ecomOrders/' . $this->seed['orders'][$number], $calls);
            static::assertSame($number, $this->activeCampaign->ecomOrders[$this->seed['orders'][$number]]['externalid'] ?? null, 'the old external id is kept');
            static::assertEquals($this->seed['connection'], $this->activeCampaign->ecomOrders[$this->seed['orders'][$number]]['connectionid'] ?? null);
        }
        static::assertFalse($this->createdCustomerOf($this->orders[$numbers[0]]['email']), 'the old e-commerce customer is updated');
        static::assertCount($ordersBefore + 2, $this->activeCampaign->ecomOrders, 'the new order and the conflicting order are created, the three matched ones are not');
        static::assertCount($customersBefore + 2, $this->activeCampaign->ecomCustomers, 'no second customer for a matched address');
        static::assertSame([], $this->deletes());
    }

    public function testFullSyncAfterTheMigrationCreatesNoDuplicateContacts(): void
    {
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set(Module::Contacts->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'deepData' => true, 'abandonedCart' => false]);
        $run = $this->dryRun(MigrationMode::ContactsOnly, null);
        $contactsBefore = $this->activeCampaign->contacts;
        $this->apply($run);
        $numbers = array_keys($this->orders);
        $customerId = $this->orders[$numbers[0]]['customerId'];
        static::assertSame((string) $this->seed['contacts'][$this->orders[$numbers[0]]['email']], $this->state(SyncEntity::Customer, $customerId, RemoteType::Contact)?->remoteId);

        $customers = array_values(array_map(static fn (array $order): string => $order['customerId'], $this->orders));
        $this->processor()->process(SyncEntity::Customer, $customers, Lane::Live, [RemoteType::Contact]);
        $this->runQueue();

        foreach ($contactsBefore as $id => $email) {
            static::assertSame($email, $this->activeCampaign->contacts[$id] ?? null, 'every existing contact is kept');
        }
        static::assertCount(\count($contactsBefore) + 2, $this->activeCampaign->contacts, 'only the two unknown buyers are new');
        $synced = array_count_values(array_map(static fn (array $request): string => $request['method'] . ' ' . $request['path'], $this->activeCampaign->requests));
        static::assertSame(5, $synced['POST contact/sync'] ?? 0);
        // the accepted old fields are fed by the plugin; no field is created or deleted (automations keep working)
        static::assertArrayNotHasKey('POST fields', $synced);
        $body = json_decode((string) $this->lastSyncOf($this->orders[$numbers[0]]['email']), true);
        static::assertIsArray($body);
        $contact = \is_array($body['contact'] ?? null) ? $body['contact'] : [];
        $fieldIds = array_map(static fn (mixed $value): string => \is_array($value) && \is_scalar($value['field'] ?? null) ? (string) $value['field'] : '', \is_array($contact['fieldValues'] ?? null) ? $contact['fieldValues'] : []);
        static::assertContains((string) $this->seed['fields']['MS_LAST_ORDER_DATE'], $fieldIds);
        static::assertContains((string) $this->seed['fields']['MS_TOTAL_SPENT'], $fieldIds);
        static::assertSame([], $this->deletes());
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_field_mapping` WHERE `connection_id` = ? AND `target_field` = ?', [Uuid::fromHexToBytes($this->connectionId), 'field:' . $this->seed['fields']['MS_ABANDONED_CART_PRODUCT']]), 'a field without a source stays as it is');
    }

    public function testParallelModeSkipsTheOrdersOfTheOldConnection(): void
    {
        $run = $this->dryRun(MigrationMode::Parallel);
        $this->apply($run);
        $numbers = array_keys($this->orders);
        static::assertNull($this->connectionRow($this->connectionId)['deep_data_adopted'] ? 'adopted' : null);
        $state = $this->state(SyncEntity::Order, $this->orders[$numbers[0]]['orderId'], RemoteType::EcomOrder);
        static::assertSame(SyncStatus::Skipped, $state?->status);
        static::assertNull($state->remoteId);

        $this->runFullSync();

        $posted = array_values(array_filter($this->activeCampaign->requests, static fn (array $request): bool => $request['method'] === 'POST' && $request['path'] === 'ecomOrders'));
        static::assertCount(2, $posted, 'the new and the conflicting order go to the own connection, the three old ones are skipped');
        foreach ($posted as $request) {
            static::assertStringContainsString('"connectionid":' . self::DEEP_DATA_ID, (string) $request['body']);
        }
        $after = $this->state(SyncEntity::Order, $this->orders[$numbers[0]]['orderId'], RemoteType::EcomOrder);
        static::assertSame(SkipReason::MIGRATED_LEGACY, $after?->lastErrorCode);
        static::assertSame([], $this->deletes());
    }

    public function testTheAdoptedConnectionAndItsOrdersAreNeverDeleted(): void
    {
        $this->apply($this->dryRun(MigrationMode::Adopt));
        $numbers = array_keys($this->orders);
        $this->activeCampaign->requests = [];

        $this->repo('order')->delete([['id' => $this->orders[$numbers[0]]['orderId'], 'versionId' => Defaults::LIVE_VERSION]], Context::createDefaultContext());
        $this->runQueue(drain: false);
        $report = $this->service(ConnectionRemover::class)->remove($this->connectionId, true, true, Context::createDefaultContext());

        static::assertSame([], $this->deletes(), 'no DELETE for the adopted connection or its orders');
        static::assertArrayHasKey($this->seed['orders'][$numbers[0]], $this->activeCampaign->ecomOrders);
        static::assertContains(['step' => 'deepDataConnection', 'status' => 'skipped', 'message' => null], $report->steps);
    }

    public function testCommandsDetectRunReportAndApply(): void
    {
        $detect = $this->command('mvx-active-campaign:migration:detect');
        static::assertSame(0, $detect->execute(['--connection' => $this->connectionId, '--format' => 'json']));
        static::assertStringContainsString('"integration": "mothership"', $detect->getDisplay());

        $dryRun = $this->command('mvx-active-campaign:migration:dry-run');
        static::assertSame(2, $dryRun->execute(['--connection' => $this->connectionId, '--mode' => 'other']));
        static::assertSame(0, $dryRun->execute(['--connection' => $this->connectionId, '--deep-data-connection' => (string) $this->seed['connection'], '--run-now' => true, '--format' => 'json']));
        $run = json_decode($dryRun->getDisplay(), true);
        static::assertIsArray($run);
        static::assertSame('reviewed', $run['status'] ?? null);
        static::assertIsString($run['id'] ?? null);

        $report = $this->command('mvx-active-campaign:migration:report');
        static::assertSame(0, $report->execute(['--connection' => $this->connectionId, '--run' => $run['id'], '--format' => 'csv']));
        static::assertStringContainsString('"order","matched"', $report->getDisplay());

        $this->db()->executeStatement('UPDATE `activecampaign_sync_run` SET `status` = \'done\' WHERE `connection_id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        $apply = $this->command('mvx-active-campaign:migration:apply');
        static::assertSame(0, $apply->execute(['--connection' => $this->connectionId, '--run' => $run['id'], '--run-now' => true, '--no-sync' => true], ['interactive' => false]));
        static::assertStringContainsString('done', $apply->getDisplay());
        static::assertSame(1, $apply->execute(['--connection' => $this->connectionId, '--run' => $run['id']], ['interactive' => false]), 'a run is applied once');
    }

    private function command(string $name): CommandTester
    {
        return new CommandTester((new Application(KernelLifecycleManager::getKernel()))->find($name));
    }

    private function dryRun(MigrationMode $mode, ?int $legacy = -1): MigrationRun
    {
        $run = $this->manager()->startDryRun($this->connectionId, $mode, $legacy === -1 ? $this->seed['connection'] : $legacy);

        return $this->runAll($run->id);
    }

    private function apply(MigrationRun $run): MigrationRun
    {
        // the resync runs of the connection setup are done (no worker in the test)
        $this->db()->executeStatement('UPDATE `activecampaign_sync_run` SET `status` = \'done\' WHERE `connection_id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        $this->manager()->apply($this->connectionId, $run->id);
        $done = $this->runAll($run->id);
        static::assertSame(MigrationStatus::Done, $done->status, (string) $done->error);

        return $done;
    }

    private function runAll(string $runId): MigrationRun
    {
        $handler = $this->service(MigrationStepHandler::class);
        for ($i = 0; $i < 100 && $handler->step($runId); ++$i) {
        }
        $run = $this->runs()->find($runId);
        static::assertInstanceOf(MigrationRun::class, $run);

        return $run;
    }

    /**
     * Runs the resync started by the apply (bulk lane) and the sync messages it queues.
     */
    private function runFullSync(): void
    {
        $resync = $this->service(ConnectionResyncHandler::class);
        foreach ($this->memoryTransport(QueueName::BULK)->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof ConnectionResyncMessage) {
                $resync($message);
            }
        }
        $this->runQueue();
    }

    /**
     * @return array<string, int>
     */
    private function report(MigrationRun $run, string $kind): array
    {
        $report = \is_array($run->counts['report'] ?? null) ? $run->counts['report'] : [];

        $counts = [];
        foreach (\is_array($report[$kind] ?? null) ? $report[$kind] : [] as $outcome => $count) {
            $counts[(string) $outcome] = \is_int($count) ? $count : -1;
        }
        ksort($counts);

        return $counts;
    }

    /**
     * @return list<string> write requests (not GET) since the last reset
     */
    private function writes(): array
    {
        return array_values(array_map(
            static fn (array $request): string => $request['method'] . ' ' . $request['path'],
            array_filter($this->activeCampaign->requests, static fn (array $request): bool => $request['method'] !== 'GET'),
        ));
    }

    /**
     * @return list<string>
     */
    private function deletes(): array
    {
        return array_values(array_filter($this->writes(), static fn (string $call): bool => str_starts_with($call, 'DELETE ')));
    }

    private function createdCustomerOf(string $email): bool
    {
        foreach ($this->activeCampaign->requests as $request) {
            if ($request['method'] === 'POST' && $request['path'] === 'ecomCustomers' && str_contains((string) $request['body'], $email)) {
                return true;
            }
        }

        return false;
    }

    private function lastSyncOf(string $email): ?string
    {
        foreach (array_reverse($this->activeCampaign->requests) as $request) {
            if ($request['path'] === 'contact/sync' && str_contains((string) $request['body'], $email)) {
                return $request['body'];
            }
        }

        return null;
    }

    private function lines(string $runId): int
    {
        return $this->countRows('SELECT COUNT(*) FROM `activecampaign_migration_item` WHERE `run_id` = ?', [Uuid::fromHexToBytes($runId)]);
    }

    private function newRecipient(string $email): void
    {
        $this->repo('newsletter_recipient')->create([[
            'email' => $email,
            'status' => 'direct',
            'hash' => Uuid::randomHex(),
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
        ]], Context::createDefaultContext());
    }

    private function clientFor(): ActiveCampaignClient
    {
        return $this->service(ConnectionClientProvider::class)->forConnection($this->connectionId);
    }

    private function manager(): MigrationManager
    {
        return $this->service(MigrationManager::class);
    }

    private function runs(): MigrationRunStore
    {
        return $this->service(MigrationRunStore::class);
    }
}
