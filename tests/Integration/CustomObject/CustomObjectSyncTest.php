<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\CustomObject;

use Mvx\ActiveCampaign\Api\ConnectionTest\AccountFeature;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Write\FeatureAvailabilityRecorder;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactHandler;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactMessage;
use Mvx\ActiveCampaign\CustomObject\Delete\CustomObjectDeleteReaction;
use Mvx\ActiveCampaign\CustomObject\Delete\DeleteCustomObjectRecordsHandler;
use Mvx\ActiveCampaign\CustomObject\Delete\DeleteCustomObjectRecordsMessage;
use Mvx\ActiveCampaign\CustomObject\Privacy\CustomObjectRecordStates;
use Mvx\ActiveCampaign\CustomObject\Review\ProductReviewPayloadBuilder;
use Mvx\ActiveCampaign\CustomObject\Schema\ProvisionCustomObjectSchemaHandler;
use Mvx\ActiveCampaign\CustomObject\Schema\ProvisionCustomObjectSchemaMessage;
use Mvx\ActiveCampaign\CustomObject\Schema\SchemaProvisioner;
use Mvx\ActiveCampaign\CustomObject\Schema\SchemaStateStore;
use Mvx\ActiveCampaign\CustomObject\Settings\CustomObjectSettingsProvider;
use Mvx\ActiveCampaign\CustomObject\Wishlist\WishlistItemPayloadBuilder;
use Mvx\ActiveCampaign\CustomObject\Writer\AbstractCustomObjectRecordWriter;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignCustomObjectIndexer;
use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizeRemoteDataHandler;
use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizeRemoteDataMessage;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Mvx\ActiveCampaign\Tests\Integration\Ecom\EcomTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Customer\SalesChannel\AddWishlistProductRoute;
use Shopware\Core\Checkout\Customer\SalesChannel\RemoveWishlistProductRoute;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;

/**
 * Acceptance criteria of the custom objects module against a fake ActiveCampaign: schemas are
 * provisioned once, reused by slug and upgraded add-only; adding a product to the wishlist (Store
 * API route) upserts a record by external id related to the customer's contact, removing it (also
 * through a deleted product, wishlist or customer) deletes the record by external id; reviews of
 * customers are records too; a plan without custom objects leaves no queue errors and keeps the
 * credentials valid; "forget me" and the export cover the records.
 */
#[CoversClass(SchemaProvisioner::class)]
#[CoversClass(WishlistItemPayloadBuilder::class)]
#[CoversClass(ProductReviewPayloadBuilder::class)]
#[CoversClass(AbstractCustomObjectRecordWriter::class)]
#[CoversClass(CustomObjectDeleteReaction::class)]
#[CoversClass(DeleteCustomObjectRecordsHandler::class)]
#[CoversClass(ActiveCampaignCustomObjectIndexer::class)]
#[CoversClass(FeatureAvailabilityRecorder::class)]
#[CoversClass(CustomObjectRecordStates::class)]
final class CustomObjectSyncTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use EcomTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    protected function setUp(): void
    {
        $this->setUpEcom();
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set(Module::CustomObjects->configKey(), true);
        $config->set(Module::Contacts->configKey(), false);
        $config->set('core.cart.wishlistEnabled', true);
        $this->db()->executeStatement(
            'UPDATE `activecampaign_connection` SET `features` = ?, `custom_object_settings` = ?, `status` = \'ok\' WHERE `id` = ?',
            [
                json_encode(['deepData' => 'available', 'customObjects' => 'available', 'crm' => 'available'], \JSON_THROW_ON_ERROR),
                json_encode(['wishlist_item' => ['enabled' => true], 'product_review' => ['enabled' => true]], \JSON_THROW_ON_ERROR),
                Uuid::fromHexToBytes($this->connectionId),
            ],
        );
        $this->setModuleToggles($this->connectionId, ['contacts' => false, 'deepData' => false, 'abandonedCart' => false, 'customObjects' => true]);
        $this->resetCustomObjects();
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testSchemasAreProvisionedOnceReusedBySlugAndUpgradedAddOnly(): void
    {
        $this->provision();
        static::assertSame(['GET customObjects/schemas', 'POST customObjects/schemas', 'GET customObjects/schemas', 'POST customObjects/schemas'], $this->calls());
        $slugs = array_map(static fn (array $schema): mixed => $schema['slug'] ?? null, array_values($this->activeCampaign->schemas));
        sort($slugs);
        static::assertSame(['shopware-product-review', 'shopware-wishlist-item'], $slugs);
        $wishlistSchema = $this->schemaRow('wishlist_item');
        static::assertSame(['ready', 1], [$wishlistSchema['status'], $wishlistSchema['version']]);
        static::assertSame([['id' => 'primary-contact', 'namespace' => 'contacts', 'hasMany' => false]], $this->activeCampaign->schemas[$wishlistSchema['schema_id']]['relationships'] ?? null);

        // up to date: nothing is sent
        $this->provision();
        static::assertSame([], $this->calls());

        // another shop (or a re-installed plugin) adopts the schema by its slug
        $this->db()->executeStatement('DELETE FROM `activecampaign_custom_object_schema`');
        $this->resetCustomObjects();
        $this->provision();
        static::assertNotContains('POST customObjects/schemas', $this->calls());
        static::assertSame($wishlistSchema['schema_id'], $this->schemaRow('wishlist_item')['schema_id']);
        static::assertCount(2, $this->activeCampaign->schemas);

        // an older schema version: missing fields are added, the merchant's own fields stay, nothing is deleted
        $schemaId = $wishlistSchema['schema_id'];
        $fields = \is_array($this->activeCampaign->schemas[$schemaId]['fields'] ?? null) ? $this->activeCampaign->schemas[$schemaId]['fields'] : [];
        $fields = array_values(array_filter($fields, static fn (mixed $field): bool => \is_array($field) && $field['id'] !== 'currency'));
        $fields[] = ['id' => 'merchant-note', 'labels' => ['singular' => 'Note', 'plural' => 'Note'], 'type' => 'textarea', 'isRequired' => false];
        $this->activeCampaign->schemas[$schemaId]['fields'] = $fields;
        $this->db()->executeStatement('UPDATE `activecampaign_custom_object_schema` SET `version` = 0 WHERE `type_key` = \'wishlist_item\'');
        $this->resetCustomObjects();
        $this->provision();
        static::assertSame(['GET customObjects/schemas/' . $schemaId, 'PUT customObjects/schemas/' . $schemaId], $this->calls());
        $ids = array_map(static fn (mixed $field): mixed => \is_array($field) ? $field['id'] : null, (array) ($this->activeCampaign->schemas[$schemaId]['fields'] ?? []));
        static::assertContains('merchant-note', $ids);
        static::assertContains('currency', $ids);
        static::assertSame(1, $this->schemaRow('wishlist_item')['version']);
        static::assertSame([], array_filter($this->calls(), static fn (string $call): bool => str_starts_with($call, 'DELETE')));
    }

    public function testSavingTheConnectionQueuesTheProvisioningAndTheAdminRouteRunsIt(): void
    {
        $this->repo('activecampaign_connection')->update(
            [['id' => $this->connectionId, 'customObjectSettings' => ['wishlist_item' => ['enabled' => true]]]],
            Context::createDefaultContext(),
        );
        $this->runAll();
        static::assertContains('POST customObjects/schemas', $this->calls());
        static::assertSame('ready', $this->schemaRow('wishlist_item')['status']);
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_custom_object_schema` WHERE `type_key` = \'product_review\''), 'switched off: no schema');

        $this->resetConnections();
        $status = $this->adminJson('POST', '/api/_action/mvx-active-campaign/connection/' . $this->connectionId . '/custom-objects/provision');
        static::assertSame('available', $status['availability']);
        $types = [];
        foreach (\is_array($status['types']) ? $status['types'] : [] as $type) {
            if (\is_array($type) && \is_string($type['key'] ?? null)) {
                $types[$type['key']] = $type;
            }
        }
        $schema = $types['wishlist_item']['schema'] ?? null;
        static::assertIsArray($schema);
        static::assertSame('ready', $schema['status'] ?? null);
        static::assertFalse($types['product_review']['enabled'] ?? null);
    }

    public function testWishlistItemsAreUpsertedWithTheContactAndDeletedByExternalId(): void
    {
        $this->provision();
        $customerId = $this->newCustomerId();
        $productId = $this->newCatalogProduct('WL-' . substr(Uuid::randomHex(), 0, 6), 79.9);

        $this->addToWishlist($customerId, $productId);
        $this->runAll();

        $itemId = $this->wishlistItemId($customerId, $productId);
        $schemaId = $this->schemaRow('wishlist_item')['schema_id'];
        static::assertSame(['POST contact/sync', 'POST customObjects/records/' . $schemaId], $this->calls());
        $record = $this->activeCampaign->customObjectRecords[$schemaId][$itemId] ?? null;
        static::assertIsArray($record);
        $contactId = array_key_first($this->activeCampaign->contacts);
        static::assertSame(['primary-contact' => [(string) $contactId]], $record['relationships']);
        $fields = array_column(\is_array($record['fields']) ? $record['fields'] : [], 'value', 'id');
        static::assertSame($productId, $fields['product-id']);
        static::assertSame(79.9, $fields['price']);
        static::assertSame('EUR', $fields['currency']);
        static::assertStringContainsString('shoes/runner-WL-', \is_string($fields['product-url'] ?? null) ? $fields['product-url'] : '');
        static::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/', \is_string($fields['added-at'] ?? null) ? $fields['added-at'] : '');
        $state = $this->state(SyncEntity::WishlistProduct, $itemId, RemoteType::CustomObjectRecord);
        static::assertSame($schemaId, $state?->remoteRefs['schemaId'] ?? null);

        // unchanged: nothing is sent again
        $this->processor()->process(SyncEntity::WishlistProduct, [$itemId]);
        $this->runAll();
        static::assertSame([], $this->calls());

        $this->removeFromWishlist($customerId, $productId);
        $this->runAll();
        static::assertSame(['DELETE customObjects/records/' . $schemaId . '/external/' . $itemId], $this->calls());
        static::assertArrayNotHasKey($itemId, $this->activeCampaign->customObjectRecords[$schemaId]);
    }

    public function testCascadedDeletesRemoveTheRecords(): void
    {
        $this->provision();
        $customerId = $this->newCustomerId();
        $first = $this->newCatalogProduct('CA-' . substr(Uuid::randomHex(), 0, 6));
        $second = $this->newCatalogProduct('CB-' . substr(Uuid::randomHex(), 0, 6));
        $this->addToWishlist($customerId, $first);
        $this->addToWishlist($customerId, $second);
        $reviewId = $this->newReview($second, $customerId);
        $this->runAll();
        $firstItem = $this->wishlistItemId($customerId, $first);
        $secondItem = $this->wishlistItemId($customerId, $second);
        $wishlistSchema = $this->schemaRow('wishlist_item')['schema_id'];
        $reviewSchema = $this->schemaRow('product_review')['schema_id'];
        static::assertCount(2, $this->activeCampaign->customObjectRecords[$wishlistSchema] ?? []);
        static::assertCount(1, $this->activeCampaign->customObjectRecords[$reviewSchema] ?? []);

        // a deleted product takes its wishlist items with it (database cascade)
        $this->repo('product')->delete([['id' => $first]], Context::createDefaultContext());
        $this->runAll();
        static::assertSame(['DELETE customObjects/records/' . $wishlistSchema . '/external/' . $firstItem], $this->calls());

        // a deleted customer: the wishlist goes, the review stays without customer; both records go
        $this->repo('customer')->delete([['id' => $customerId]], Context::createDefaultContext());
        $this->runAll();
        $calls = $this->calls();
        sort($calls);
        static::assertSame([
            'DELETE customObjects/records/' . $reviewSchema . '/external/' . $reviewId,
            'DELETE customObjects/records/' . $wishlistSchema . '/external/' . $secondItem,
        ], $calls);
        static::assertSame(1, $this->countRows('SELECT COUNT(*) FROM `product_review` WHERE `id` = ?', [Uuid::fromHexToBytes($reviewId)]));
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `remote_type` = \'custom_object\''), 'no state outlives the records');
    }

    public function testReviewsOfCustomersAreRecordsAndGuestReviewsAreSkipped(): void
    {
        $this->provision();
        $customerId = $this->newCustomerId();
        $productId = $this->newCatalogProduct('RV-' . substr(Uuid::randomHex(), 0, 6));
        $reviewId = $this->newReview($productId, $customerId, false);
        $guestReview = $this->newReview($productId, null);
        $this->runAll();

        $schemaId = $this->schemaRow('product_review')['schema_id'];
        static::assertSame(['POST contact/sync', 'POST customObjects/records/' . $schemaId], $this->calls());
        $fields = array_column((array) ($this->activeCampaign->customObjectRecords[$schemaId][$reviewId]['fields'] ?? []), 'value', 'id');
        static::assertSame(['no', 4.0, 'Great shoes'], [$fields['approved'] ?? null, $fields['rating'] ?? null, $fields['title'] ?? null]);
        static::assertNull($this->state(SyncEntity::ProductReview, $guestReview, RemoteType::CustomObjectRecord), 'no contact and no state for guests');

        $this->repo('product_review')->update([['id' => $reviewId, 'status' => true]], Context::createDefaultContext());
        $this->runAll();
        static::assertSame(['POST customObjects/records/' . $schemaId], $this->calls(), 'the contact id comes from the state');
        $fields = array_column((array) ($this->activeCampaign->customObjectRecords[$schemaId][$reviewId]['fields'] ?? []), 'value', 'id');
        static::assertSame('yes', $fields['approved'] ?? null);
    }

    public function testExistingRecordsAreSentOnceTheSchemaIsReady(): void
    {
        $customerId = $this->newCustomerId();
        $productId = $this->newCatalogProduct('BF-' . substr(Uuid::randomHex(), 0, 6));
        $this->addToWishlist($customerId, $productId);
        $this->runAll();
        static::assertSame([], $this->calls(), 'skipped while the schema is missing');
        $itemId = $this->wishlistItemId($customerId, $productId);
        static::assertNull($this->state(SyncEntity::WishlistProduct, $itemId, RemoteType::CustomObjectRecord));

        $this->provision();
        $this->runAll();
        $schemaId = $this->schemaRow('wishlist_item')['schema_id'];
        static::assertArrayHasKey($itemId, $this->activeCampaign->customObjectRecords[$schemaId] ?? [], 'back-filled by the re-index');
    }

    public function testAPlanWithoutCustomObjectsLeavesNoQueueErrorsAndKeepsTheCredentials(): void
    {
        $this->activeCampaign->override('POST', 'customObjects/schemas', FakeActiveCampaign::json(['message' => 'Your plan does not include custom objects'], 403));
        $this->provision();

        static::assertSame('ok', $this->connectionRow($this->connectionId)['status'], 'the API key is fine');
        static::assertSame('unavailable', $this->feature());
        static::assertSame('unavailable', $this->schemaRow('wishlist_item')['status']);
        $status = $this->adminJson('GET', '/api/_action/mvx-active-campaign/connection/' . $this->connectionId . '/custom-objects');
        static::assertSame('unavailable', $status['availability']);

        $customerId = $this->newCustomerId();
        $this->addToWishlist($customerId, $this->newCatalogProduct('NA-' . substr(Uuid::randomHex(), 0, 6)));
        $this->runAll();
        static::assertSame([], $this->calls());
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `remote_type` = \'custom_object\''), 'gated: no state, no messages');
    }

    public function testARecordRejectedByThePlanIsSkippedAndTheCredentialsStayValid(): void
    {
        $this->provision();
        $schemaId = $this->schemaRow('wishlist_item')['schema_id'];
        $this->activeCampaign->override('POST', 'customObjects/records/' . $schemaId, FakeActiveCampaign::json(['message' => 'Forbidden'], 403));
        $customerId = $this->newCustomerId();
        $productId = $this->newCatalogProduct('RJ-' . substr(Uuid::randomHex(), 0, 6));
        $this->addToWishlist($customerId, $productId);
        $this->runAll();

        static::assertSame('ok', $this->connectionRow($this->connectionId)['status']);
        static::assertSame('unavailable', $this->feature());
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `status` = \'failed\''), 'no failures in the queue');
        static::assertSame('module_disabled', $this->state(SyncEntity::WishlistProduct, $this->wishlistItemId($customerId, $productId), RemoteType::CustomObjectRecord)?->lastErrorCode);

        // later changes are gated
        $this->addToWishlist($customerId, $this->newCatalogProduct('RK-' . substr(Uuid::randomHex(), 0, 6)));
        $this->runAll();
        static::assertSame([], $this->calls());
    }

    public function testForgetMeDeletesTheRecordsAndTheExportListsThem(): void
    {
        $this->provision();
        $customerId = $this->newCustomerId();
        $productId = $this->newCatalogProduct('GD-' . substr(Uuid::randomHex(), 0, 6));
        $this->addToWishlist($customerId, $productId);
        $reviewId = $this->newReview($productId, $customerId);
        $this->runAll();
        $itemId = $this->wishlistItemId($customerId, $productId);

        $export = $this->adminJson('GET', '/api/_action/mvx-active-campaign/privacy/export?customerId=' . $customerId);
        $local = \is_array($export['local'] ?? null) ? $export['local'] : [];
        $exported = array_column(\is_array($local['customObjectRecords'] ?? null) ? $local['customObjectRecords'] : [], 'entityId');
        sort($exported);
        $expected = [$itemId, $reviewId];
        sort($expected);
        static::assertSame($expected, $exported);

        $this->adminJson('POST', '/api/_action/mvx-active-campaign/privacy/erase', ['customerId' => $customerId, 'mode' => 'delete']);
        $this->runAll();
        $calls = $this->calls();
        static::assertContains('DELETE customObjects/records/' . $this->schemaRow('wishlist_item')['schema_id'] . '/external/' . $itemId, $calls);
        static::assertContains('DELETE customObjects/records/' . $this->schemaRow('product_review')['schema_id'] . '/external/' . $reviewId, $calls);
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `remote_type` = \'custom_object\''));

        // the wishlist and the review stay in Shopware and are never sent again
        $this->repo('product_review')->update([['id' => $reviewId, 'title' => 'Changed']], Context::createDefaultContext());
        $this->runAll();
        static::assertSame([], $this->calls());
    }

    private function provision(): void
    {
        $this->activeCampaign->requests = [];
        $this->service(ProvisionCustomObjectSchemaHandler::class)(new ProvisionCustomObjectSchemaMessage($this->connectionId));
        $this->resetConnections();
    }

    private function resetCustomObjects(): void
    {
        $this->service(SchemaStateStore::class)->reset();
        $this->service(CustomObjectSettingsProvider::class)->reset();
        $this->resetConnections();
    }

    /**
     * @return array{schema_id: string, status: string, version: int}
     */
    private function schemaRow(string $typeKey): array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT `schema_id`, `status`, `version` FROM `activecampaign_custom_object_schema` WHERE `connection_id` = ? AND `type_key` = ?',
            [Uuid::fromHexToBytes($this->connectionId), $typeKey],
        );
        static::assertIsArray($row, 'no schema state of ' . $typeKey);
        static::assertIsString($row['status']);
        static::assertIsNumeric($row['version']);

        return ['schema_id' => \is_string($row['schema_id']) ? $row['schema_id'] : '', 'status' => $row['status'], 'version' => (int) $row['version']];
    }

    private function feature(): mixed
    {
        $json = $this->db()->fetchOne('SELECT `features` FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        $features = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($features) ? ($features[AccountFeature::CustomObjects->value] ?? null) : null;
    }

    private function salesChannelContext(string $customerId): SalesChannelContext
    {
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);

        return $factory->create(Uuid::randomHex(), TestDefaults::SALES_CHANNEL, [SalesChannelContextService::CUSTOMER_ID => $customerId]);
    }

    private function addToWishlist(string $customerId, string $productId): void
    {
        $context = $this->salesChannelContext($customerId);
        $customer = $context->getCustomer();
        static::assertInstanceOf(CustomerEntity::class, $customer);
        $this->service(AddWishlistProductRoute::class)->add($productId, $context, $customer);
    }

    private function removeFromWishlist(string $customerId, string $productId): void
    {
        $context = $this->salesChannelContext($customerId);
        $customer = $context->getCustomer();
        static::assertInstanceOf(CustomerEntity::class, $customer);
        $this->service(RemoveWishlistProductRoute::class)->delete($productId, $context, $customer);
    }

    private function wishlistItemId(string $customerId, string $productId): string
    {
        $id = $this->db()->fetchOne(
            'SELECT LOWER(HEX(wp.`id`)) FROM `customer_wishlist_product` wp JOIN `customer_wishlist` w ON w.`id` = wp.`customer_wishlist_id`
             WHERE w.`customer_id` = ? AND wp.`product_id` = ?',
            [Uuid::fromHexToBytes($customerId), Uuid::fromHexToBytes($productId)],
        );
        static::assertIsString($id);

        return $id;
    }

    private function newReview(string $productId, ?string $customerId, bool $approved = true): string
    {
        $id = Uuid::randomHex();
        $this->repo('product_review')->create([[
            'id' => $id,
            'productId' => $productId,
            'customerId' => $customerId,
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
            'externalUser' => $customerId === null ? 'Guest' : null,
            'title' => 'Great shoes',
            'content' => 'Comfortable and light.',
            'points' => 4,
            'status' => $approved,
        ]], Context::createDefaultContext());

        return $id;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function adminJson(string $method, string $path, array $body = []): array
    {
        $browser = $this->getBrowser();
        $browser->request($method, $path, [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body === [] ? '' : json_encode($body, \JSON_THROW_ON_ERROR));
        $content = (string) $browser->getResponse()->getContent();
        static::assertSame(200, $browser->getResponse()->getStatusCode(), $content);
        $decoded = json_decode($content === '' ? '{}' : $content, true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * Handles the plugin's queued messages (live and bulk, delays ignored) and the indexing messages
     * until every queue is empty; the requests of the run are kept.
     */
    private function runAll(int $limit = 300): void
    {
        $this->drainCoreQueue();
        $this->activeCampaign->requests = [];
        for ($i = 0; $i < $limit; ++$i) {
            $envelope = null;
            foreach ([QueueName::LIVE, QueueName::BULK] as $name) {
                $sent = array_values([...$this->memoryTransport($name)->getSent()]);
                $envelope = $sent[$this->handled[$name] ?? 0] ?? null;
                if ($envelope !== null) {
                    $this->handled[$name] = ($this->handled[$name] ?? 0) + 1;

                    break;
                }
            }
            if ($envelope === null) {
                if ($this->drainCoreQueue() === []) {
                    return;
                }

                continue;
            }
            $message = $envelope->getMessage();
            match (true) {
                $message instanceof AbstractSyncRecordsMessage => $this->service(SyncRecordsHandler::class)($message),
                $message instanceof ProvisionCustomObjectSchemaMessage => $this->service(ProvisionCustomObjectSchemaHandler::class)($message),
                $message instanceof DeleteCustomObjectRecordsMessage => $this->service(DeleteCustomObjectRecordsHandler::class)($message),
                $message instanceof DeleteContactMessage => $this->service(DeleteContactHandler::class)($message),
                $message instanceof AnonymizeRemoteDataMessage => $this->service(AnonymizeRemoteDataHandler::class)($message),
                default => null,
            };
        }
        static::fail('The queue did not drain.');
    }
}
