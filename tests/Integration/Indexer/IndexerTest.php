<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Indexer;

use Mvx\ActiveCampaign\Admin\Controller\ReindexController;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignOrderIndexer;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignProductIndexer;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Indexer\Reindexer;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Queue\SyncContactMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncEcomCustomerMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncOrderMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncProductMessage;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryStates;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acceptance criteria of the indexers: one message per real change, none for unchanged records,
 * drafts or gated channels; batched imports; full reindex on the bulk lane; --only / --skip and the
 * administration route. ActiveCampaign is never called.
 */
#[CoversClass(ActiveCampaignContactIndexer::class)]
#[CoversClass(ActiveCampaignOrderIndexer::class)]
#[CoversClass(ActiveCampaignProductIndexer::class)]
#[CoversClass(RecordChangeProcessor::class)]
#[CoversClass(Reindexer::class)]
#[CoversClass(ReindexController::class)]
final class IndexerTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL]);
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testIndexersAreRegisteredWithTheirOptions(): void
    {
        $indexers = $this->registry()->getIndexers();

        static::assertSame(
            [ActiveCampaignContactIndexer::OPTION_CONTACT, ActiveCampaignContactIndexer::OPTION_ECOM_CUSTOMER, ActiveCampaignContactIndexer::OPTION_ORDER_AGGREGATES],
            $indexers[ActiveCampaignContactIndexer::NAME] ?? null,
        );
        static::assertSame([], $indexers[ActiveCampaignOrderIndexer::NAME] ?? null);
        static::assertSame([], $indexers[ActiveCampaignProductIndexer::NAME] ?? null);
        $names = array_keys($indexers);
        static::assertGreaterThan(array_search('customer.indexer', $names, true), array_search(ActiveCampaignContactIndexer::NAME, $names, true), 'after the core indexers');
    }

    public function testAdminEditQueuesOneMessageAndAnUnchangedSaveNone(): void
    {
        $customerId = $this->newCustomerId();
        static::assertCount(1, $this->syncMessages(QueueName::LIVE, SyncContactMessage::class), 'new customer');
        $this->settle();

        $this->patchCustomer($customerId, ['firstName' => 'Erika']);
        $contacts = $this->syncMessages(QueueName::LIVE, SyncContactMessage::class);
        static::assertCount(1, $contacts);
        static::assertSame([$customerId], $contacts[0]->entityIds);
        static::assertSame($this->connectionId, $contacts[0]->connectionId);
        static::assertSame(Lane::Live, $contacts[0]->lane);
        static::assertCount(1, $this->syncMessages(QueueName::LIVE, SyncEcomCustomerMessage::class));

        $this->patchCustomer($customerId, ['firstName' => 'Erika']);
        static::assertCount(2, $this->syncMessages(), 'same data again: nothing new');

        // after the send: an unchanged save, an unmapped field and a login send nothing
        $this->markSynced(SyncEntity::Customer, $customerId, RemoteType::Contact);
        $this->markSynced(SyncEntity::Customer, $customerId, RemoteType::EcomCustomer);
        $this->patchCustomer($customerId, ['firstName' => 'Erika']);
        $this->patchCustomer($customerId, ['birthday' => '1990-01-01']);
        $this->repo('customer')->update([['id' => $customerId, 'lastLogin' => new \DateTimeImmutable()]], Context::createDefaultContext());
        static::assertCount(2, $this->syncMessages());

        $this->patchCustomer($customerId, ['lastName' => 'Musterfrau']);
        static::assertCount(4, $this->syncMessages());
        static::assertSame([], $this->activeCampaign->requests, 'the indexer never calls ActiveCampaign');
    }

    public function testChildRecordsQueueTheirRoot(): void
    {
        $customerId = $this->newCustomerId();
        $this->settle();

        $this->repo('customer_address')->update([['id' => $customerId, 'city' => 'Berlin']], Context::createDefaultContext());
        static::assertSame([$customerId], self::idsOf($this->syncMessages(QueueName::LIVE, SyncContactMessage::class)), 'address');

        $this->settle();
        $this->repo('customer')->update([['id' => $customerId, 'tags' => [['name' => 'vip-' . Uuid::randomHex()]]]], Context::createDefaultContext());
        static::assertSame([$customerId], self::idsOf($this->syncMessages(QueueName::LIVE, SyncContactMessage::class)), 'tag');
    }

    public function testNewsletterRecipientGoesToItsCustomerOrItself(): void
    {
        $customerId = $this->newCustomerId();
        $email = $this->db()->fetchOne('SELECT `email` FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]);
        $this->settle();

        $this->repo('newsletter_recipient')->create([[
            'email' => $email, 'status' => 'optIn', 'hash' => Uuid::randomHex(),
            'salesChannelId' => TestDefaults::SALES_CHANNEL, 'languageId' => Defaults::LANGUAGE_SYSTEM,
        ]], Context::createDefaultContext());
        $messages = $this->syncMessages(QueueName::LIVE, SyncContactMessage::class);
        static::assertCount(1, $messages);
        static::assertSame(SyncEntity::Customer, $messages[0]->entity);
        static::assertSame([$customerId], $messages[0]->entityIds);

        $this->resetIndexing();
        $recipientId = $this->newNewsletterRecipientId();
        $messages = $this->syncMessages(QueueName::LIVE, SyncContactMessage::class);
        static::assertCount(1, $messages);
        static::assertSame(SyncEntity::NewsletterRecipient, $messages[0]->entity);
        static::assertSame([$recipientId], $messages[0]->entityIds);
    }

    public function testOrderDraftsAreIgnoredUntilTheMerge(): void
    {
        $orderId = $this->newOrderId();
        static::assertCount(1, $this->syncMessages(QueueName::LIVE, SyncOrderMessage::class));
        $this->resetIndexing();

        $context = Context::createDefaultContext();
        $versionId = $this->repo('order')->createVersion($orderId, $context);
        $versionContext = $context->createWithVersionId($versionId);
        $lineItemId = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `order_line_item` WHERE `order_id` = ? LIMIT 1', [Uuid::fromHexToBytes($orderId)]);
        $this->repo('order_line_item')->update([['id' => $lineItemId, 'quantity' => 5]], $versionContext);
        $this->repo('order')->update([['id' => $orderId, 'customerComment' => 'draft']], $versionContext);

        static::assertSame([], $this->syncMessages(), 'draft writes send nothing');
        static::assertSame(1, $this->countRows(
            'SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `order_id` = ? AND `order_version_id` = ?',
            [Uuid::fromHexToBytes($orderId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        ), 'the live order only');
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `order_version_id` = ?', [Uuid::fromHexToBytes($versionId)]));

        $this->markSynced(SyncEntity::Order, $orderId, RemoteType::EcomOrder);
        $this->repo('order')->merge($versionId, $context);
        static::assertSame([$orderId], self::idsOf($this->syncMessages(QueueName::LIVE, SyncOrderMessage::class)), 'merged: the order changed');
    }

    public function testDeliveryStateTransitionQueuesTheOrder(): void
    {
        $orderId = $this->newOrderId();
        $this->settle();

        $deliveryId = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `order_delivery` WHERE `order_id` = ?', [Uuid::fromHexToBytes($orderId)]);
        static::assertIsString($deliveryId);
        $stateMachine = static::getContainer()->get(StateMachineRegistry::class);
        static::assertInstanceOf(StateMachineRegistry::class, $stateMachine);
        $stateMachine->transition(new Transition('order_delivery', $deliveryId, 'ship', 'stateId'), Context::createDefaultContext());

        static::assertSame([$orderId], self::idsOf($this->syncMessages(QueueName::LIVE, SyncOrderMessage::class)));
        static::assertNotNull($this->store()->find(new SyncStateKey(SyncEntity::Order, $orderId, $this->connectionId, RemoteType::EcomOrder)));
        static::assertSame(OrderDeliveryStates::STATE_SHIPPED, $this->db()->fetchOne(
            'SELECT s.`technical_name` FROM `order_delivery` d JOIN `state_machine_state` s ON s.`id` = d.`state_id` WHERE d.`id` = ?',
            [Uuid::fromHexToBytes($deliveryId)],
        ));
    }

    public function testOrderWritesRehashTheCustomerAggregates(): void
    {
        $customerId = Uuid::randomHex();
        $orderId = Uuid::randomHex();
        $context = Context::createDefaultContext();
        $this->repo('order')->create($this->getOrderData($orderId, $context, $customerId), $context);
        $this->settle();

        $stateMachine = static::getContainer()->get(StateMachineRegistry::class);
        static::assertInstanceOf(StateMachineRegistry::class, $stateMachine);
        $stateMachine->transition(new Transition('order', $orderId, 'cancel', 'stateId'), $context);

        static::assertSame([$customerId], self::idsOf($this->syncMessages(QueueName::LIVE, SyncContactMessage::class)), 'cancelled orders do not count');
        static::assertSame([$orderId], self::idsOf($this->syncMessages(QueueName::LIVE, SyncOrderMessage::class)));
    }

    public function testProductChangesQueueTheProductAndItsVariants(): void
    {
        $productId = $this->newProductId();
        $this->addVisibility($productId, TestDefaults::SALES_CHANNEL);
        $variantId = Uuid::randomHex();
        $this->repo('product')->create([['id' => $variantId, 'parentId' => $productId, 'productNumber' => 'v-' . $variantId, 'stock' => 1]], Context::createDefaultContext());
        $this->settle();

        $this->repo('product')->update([['id' => $productId, 'price' => [['currencyId' => Defaults::CURRENCY, 'gross' => 20, 'net' => 16.81, 'linked' => false]]]], Context::createDefaultContext());

        $ids = self::idsOf($this->syncMessages(QueueName::LIVE, SyncProductMessage::class));
        sort($ids);
        $expected = [$productId, $variantId];
        sort($expected);
        static::assertSame($expected, $ids, 'the variant inherits the price');

        $this->settle();
        $this->repo('product_translation')->upsert([['productId' => $productId, 'languageId' => Defaults::LANGUAGE_SYSTEM, 'name' => 'Renamed']], Context::createDefaultContext());
        static::assertContains($productId, self::idsOf($this->syncMessages(QueueName::LIVE, SyncProductMessage::class)), 'translation');
    }

    public function testProductVisibleInTwoConnectedChannelsGoesToBothConnections(): void
    {
        [$otherChannel] = array_values(array_diff($this->salesChannelIds(2), [TestDefaults::SALES_CHANNEL]));
        $otherHost = 'other-' . substr(Uuid::randomHex(), 0, 8) . '.api-us1.com';
        $this->activeCampaign->account($otherHost, self::TOKEN);
        $otherConnection = $this->saveConnection(['apiUrl' => 'https://' . $otherHost, 'apiKey' => self::TOKEN, 'salesChannelIds' => [$otherChannel]]);
        $this->setModuleToggles($otherConnection, ['productCatalog' => true]);
        $productId = $this->newProductId();
        $this->resetIndexing();

        $this->addVisibility($productId, TestDefaults::SALES_CHANNEL);
        $this->addVisibility($productId, $otherChannel);

        $connections = array_map(static fn (AbstractSyncRecordsMessage $message): string => $message->connectionId, $this->syncMessages(QueueName::LIVE, SyncProductMessage::class));
        sort($connections);
        $expected = [$this->connectionId, $otherConnection];
        sort($expected);
        static::assertSame($expected, array_values(array_unique($connections)));
    }

    public function testGatedRecordsGetNoStateAndNoMessage(): void
    {
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);

        // module off in the plugin configuration
        $config->set(Module::Contacts->configKey(), false);
        $config->set(Module::DeepData->configKey(), false);
        $this->resetConnections();
        $customerId = $this->newCustomerId();
        static::assertSame([], $this->syncMessages());
        static::assertSame(0, $this->stateRows(SyncEntity::Customer, $customerId));

        // inactive connection
        $config->set(Module::Contacts->configKey(), true);
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `active` = 0 WHERE `id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        $this->resetConnections();
        $this->patchCustomer($customerId, ['firstName' => 'Inactive']);
        static::assertSame([], $this->syncMessages());

        // customer of a channel without a connection
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `active` = 1 WHERE `id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        [$otherChannel] = array_values(array_diff($this->salesChannelIds(2), [TestDefaults::SALES_CHANNEL]));
        $this->resetConnections();
        $this->repo('customer')->update([['id' => $customerId, 'salesChannelId' => $otherChannel]], Context::createDefaultContext());
        static::assertSame([], $this->syncMessages());
        static::assertSame(0, $this->stateRows(SyncEntity::Customer, $customerId));
    }

    public function testWithoutBuildersTheIndexersDoNothing(): void
    {
        TestPayloadBuilder::reset(false);

        $customerId = $this->newCustomerId();

        // only the production contact builder remains: no e-commerce customer state or message
        static::assertSame([], $this->syncMessages(QueueName::LIVE, SyncEcomCustomerMessage::class));
        static::assertSame(1, $this->stateRows(SyncEntity::Customer, $customerId));
        $productId = $this->newProductId();
        $this->addVisibility($productId, TestDefaults::SALES_CHANNEL);
        static::assertSame([], $this->syncMessages(QueueName::LIVE, SyncProductMessage::class));
        static::assertSame(0, $this->stateRows(SyncEntity::Product, $productId));
    }

    public function testSyncApiImportIsIndexedInBatchesOnTheBulkLane(): void
    {
        foreach ([[], ['HTTP_indexing-behavior' => 'use-queue-indexing']] as $headers) {
            $this->resetIndexing();
            $payload = [];
            for ($i = 0; $i < 510; ++$i) {
                $payload[] = $this->customerPayload(Uuid::randomHex());
            }

            $browser = $this->getBrowser();
            $browser->request('POST', '/api/_action/sync', [], [], ['CONTENT_TYPE' => 'application/json'] + $headers, json_encode([
                ['key' => 'customers', 'action' => 'upsert', 'entity' => 'customer', 'payload' => $payload],
            ], \JSON_THROW_ON_ERROR));
            static::assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
            static::assertSame([], $this->syncMessages(QueueName::LIVE), 'large writes are indexed on the queue');

            static::assertNotSame([], $this->drainCoreQueue());
            $bulk = $this->syncMessages(QueueName::BULK, SyncContactMessage::class);
            static::assertCount(11, $bulk, 'ceil(510 / 50) messages');
            static::assertCount(510, self::idsOf($bulk));
            static::assertSame([], $this->syncMessages(QueueName::LIVE));
        }
    }

    public function testFullReindexRunsOnTheBulkLaneAndOnlyOnce(): void
    {
        $this->seedCustomers(600);
        $this->settle();
        $channelCustomers = $this->countRows('SELECT COUNT(*) FROM `customer` WHERE `sales_channel_id` = ?', [Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL)])
            - $this->countRows('SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `remote_type` = ? AND `status` = ?', ['contact', 'synced']);

        $this->registry()->index(false, [], [ActiveCampaignContactIndexer::NAME]);

        static::assertSame([], $this->syncMessages(QueueName::LIVE));
        $bulk = $this->syncMessages(QueueName::BULK, SyncContactMessage::class);
        static::assertCount($channelCustomers, array_unique(self::idsOf($bulk)), 'every customer of the connected channel');
        foreach ($bulk as $message) {
            static::assertLessThanOrEqual(50, \count($message->entityIds));
            static::assertSame(Lane::Bulk, $message->lane);
        }
        static::assertSame([], $this->activeCampaign->requests);

        // a second run with nothing changed queues nothing
        $this->settle();
        $this->registry()->index(false, [], [ActiveCampaignContactIndexer::NAME]);
        static::assertSame([], $this->syncMessages(QueueName::BULK));
    }

    public function testQueryCountPerBatchDoesNotGrowWithTheBatch(): void
    {
        $ids = $this->seedCustomers(210);
        $this->resetIndexing();

        // queries without the ones of the message bus (one per message)
        $counts = [];
        foreach ([\array_slice($ids, 0, 10), \array_slice($ids, 10, 200)] as $batch) {
            $before = $this->queryCount();
            $outcome = $this->processor()->process(SyncEntity::Customer, $batch, Lane::Bulk);
            $counts[] = ['queries' => $this->queryCount() - $before, 'messages' => $outcome->messages, 'enqueued' => $outcome->enqueued];
        }

        static::assertSame(\count($ids) * 2, $counts[0]['enqueued'] + $counts[1]['enqueued']);
        static::assertLessThanOrEqual(
            $counts[0]['queries'] - $counts[0]['messages'],
            $counts[1]['queries'] - $counts[1]['messages'],
            'no query per record: ' . json_encode($counts),
        );
    }

    public function testRefreshIndexCommandHonoursOnlyAndSkip(): void
    {
        $productId = $this->newProductId();
        $this->addVisibility($productId, TestDefaults::SALES_CHANNEL);
        $this->newCustomerId();
        $this->resetSyncState();

        $this->refreshIndex(['--only' => ActiveCampaignProductIndexer::NAME]);
        static::assertNotSame([], $this->syncMessages(QueueName::BULK, SyncProductMessage::class));
        static::assertSame([], $this->syncMessages(QueueName::BULK, SyncContactMessage::class));

        $this->resetSyncState();
        $this->refreshIndex(['--only' => ActiveCampaignContactIndexer::NAME . ',' . ActiveCampaignOrderIndexer::NAME, '--skip' => ActiveCampaignContactIndexer::NAME]);
        static::assertSame([], $this->syncMessages(QueueName::BULK, SyncContactMessage::class));

        $this->resetSyncState();
        $this->refreshIndex(['--only' => ActiveCampaignContactIndexer::NAME, '--skip' => ActiveCampaignContactIndexer::OPTION_ECOM_CUSTOMER]);
        static::assertNotSame([], $this->syncMessages(QueueName::BULK, SyncContactMessage::class));
        static::assertSame([], $this->syncMessages(QueueName::BULK, SyncEcomCustomerMessage::class), 'option skipped');
    }

    public function testIndexingSkipHeaderOfTheSyncApiSkipsTheIndexer(): void
    {
        $customerId = $this->newCustomerId();
        $this->settle();

        foreach ([ActiveCampaignContactIndexer::NAME => 0, ActiveCampaignContactIndexer::OPTION_ECOM_CUSTOMER => 1] as $skip => $expected) {
            $browser = $this->getBrowser();
            $browser->request('POST', '/api/_action/sync', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_indexing-skip' => $skip], json_encode([
                ['key' => 'customer', 'action' => 'upsert', 'entity' => 'customer', 'payload' => [['id' => $customerId, 'firstName' => 'Skip ' . $expected]]],
            ], \JSON_THROW_ON_ERROR));
            static::assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode());

            static::assertSame([], $this->syncMessages(QueueName::LIVE, SyncEcomCustomerMessage::class), $skip);
            static::assertCount($expected, $this->syncMessages(QueueName::LIVE, SyncContactMessage::class), $skip);
        }
    }

    public function testCustomerGroupRenameQueuesItsCustomers(): void
    {
        $groupId = Uuid::randomHex();
        $this->repo('customer_group')->create([['id' => $groupId, 'name' => 'Wholesale']], Context::createDefaultContext());
        $member = $this->newCustomerId();
        $other = $this->newCustomerId();
        $this->repo('customer')->update([['id' => $member, 'groupId' => $groupId]], Context::createDefaultContext());
        $this->settle();

        $this->repo('customer_group')->update([['id' => $groupId, 'name' => 'Resellers']], Context::createDefaultContext());

        static::assertSame([$member], self::idsOf($this->syncMessages(QueueName::BULK, SyncContactMessage::class)));
    }

    public function testAdminRouteStartsTheReindexOnTheQueue(): void
    {
        $productId = $this->newProductId();
        $this->addVisibility($productId, TestDefaults::SALES_CHANNEL);
        $this->resetSyncState();

        $browser = $this->getBrowser();
        $browser->request('POST', '/api/_action/mvx-active-campaign/reindex', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['types' => ['product']], \JSON_THROW_ON_ERROR));
        static::assertSame(Response::HTTP_ACCEPTED, $browser->getResponse()->getStatusCode());
        static::assertSame(['indexers' => [ActiveCampaignProductIndexer::NAME]], json_decode((string) $browser->getResponse()->getContent(), true));

        static::assertNotSame([], $this->drainCoreQueue());
        static::assertContains($productId, self::idsOf($this->syncMessages(QueueName::BULK, SyncProductMessage::class)));
        static::assertSame([], $this->syncMessages(QueueName::BULK, SyncContactMessage::class));

        $browser->request('POST', '/api/_action/mvx-active-campaign/reindex', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['types' => ['unknown']], \JSON_THROW_ON_ERROR));
        static::assertSame(Response::HTTP_BAD_REQUEST, $browser->getResponse()->getStatusCode());

        $this->authorizeBrowser($browser, [], ['activecampaign_connection:read']);
        $browser->request('POST', '/api/_action/mvx-active-campaign/reindex', [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
        static::assertSame(Response::HTTP_FORBIDDEN, $browser->getResponse()->getStatusCode());
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers
     */
    private function patchCustomer(string $customerId, array $data, array $headers = []): void
    {
        $browser = $this->getBrowser();
        $browser->request('PATCH', '/api/customer/' . $customerId, [], [], ['CONTENT_TYPE' => 'application/json'] + $headers, json_encode($data, \JSON_THROW_ON_ERROR));
        static::assertSame(Response::HTTP_NO_CONTENT, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
    }

    /**
     * Records the queued change as sent, as the queue handler would.
     */
    private function markSynced(SyncEntity $entity, string $entityId, RemoteType $remoteType): void
    {
        $key = new SyncStateKey($entity, $entityId, $this->connectionId, $remoteType);
        $state = $this->store()->find($key);
        static::assertNotNull($state, 'queued before');
        static::assertNotNull($state->pendingHash);
        $this->store()->markSynced($key, '1', [], $state->pendingHash, new \DateTimeImmutable());
    }

    /**
     * Every queued change counts as sent (as after a worker run) and the queues are emptied.
     */
    private function settle(): void
    {
        $this->db()->executeStatement(
            "UPDATE `activecampaign_sync_state` SET `payload_hash` = `pending_hash`, `pending_hash` = NULL, `status` = 'synced'
             WHERE `status` = 'pending' AND `pending_hash` IS NOT NULL",
        );
        $this->resetIndexing();
    }

    /**
     * Forgets all sync state (as before the first full reindex) and empties the queues.
     */
    private function resetSyncState(): void
    {
        $this->db()->executeStatement('DELETE FROM `activecampaign_sync_state`');
        $this->resetIndexing();
    }

    private function addVisibility(string $productId, string $salesChannelId): void
    {
        $this->repo('product_visibility')->create([[
            'productId' => $productId, 'salesChannelId' => $salesChannelId, 'visibility' => 30,
        ]], Context::createDefaultContext());
    }

    /**
     * @return array<string, mixed>
     */
    private function customerPayload(string $id): array
    {
        return [
            'id' => $id,
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'groupId' => TestDefaults::FALLBACK_CUSTOMER_GROUP,
            'defaultPaymentMethodId' => $this->getValidPaymentMethodId(),
            'defaultBillingAddress' => [
                'id' => $id, 'countryId' => $this->getValidCountryId(), 'salutationId' => $this->getValidSalutationId(),
                'firstName' => 'Import', 'lastName' => 'Customer', 'street' => 'Street 1', 'zipcode' => '12345', 'city' => 'Town',
            ],
            'defaultShippingAddressId' => $id,
            'customerNumber' => 'IMP-' . substr($id, 0, 10),
            'email' => 'import-' . $id . '@example.com',
            'firstName' => 'Import',
            'lastName' => 'Customer',
            'salutationId' => $this->getValidSalutationId(),
        ];
    }

    /**
     * Copies of one customer, inserted with plain SQL (no indexing).
     *
     * @return list<string>
     */
    private function seedCustomers(int $count): array
    {
        $templateId = $this->newCustomerId();
        $columns = array_values(array_filter(
            $this->db()->fetchFirstColumn('SELECT `COLUMN_NAME` FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = \'customer\' AND `EXTRA` NOT LIKE \'%GENERATED%\''),
            static fn (mixed $column): bool => \is_string($column) && !\in_array($column, ['id', 'email', 'customer_number', 'auto_increment'], true),
        ));
        $list = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $columns));

        $ids = [];
        for ($i = 0; $i < $count; ++$i) {
            $id = Uuid::randomHex();
            $this->db()->executeStatement(
                'INSERT INTO `customer` (`id`, `email`, `customer_number`, ' . $list . ')
                 SELECT ?, ?, ?, ' . $list . ' FROM `customer` WHERE `id` = ?',
                [Uuid::fromHexToBytes($id), 'seed-' . $id . '@example.com', 'S-' . $id, Uuid::fromHexToBytes($templateId)],
            );
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * @param array<string, string> $options
     */
    private function refreshIndex(array $options): void
    {
        $application = new Application(static::getKernel());
        $tester = new CommandTester($application->find('dal:refresh:index'));
        $tester->execute($options + ['--no-progress' => true]);
        $tester->assertCommandIsSuccessful();
    }
}
