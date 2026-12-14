<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Ecom;

use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Ecom\Product\DeleteProductsHandler;
use Mvx\ActiveCampaign\Ecom\Product\ProductBatchWriter;
use Mvx\ActiveCampaign\Ecom\Product\ProductDeleteReaction;
use Mvx\ActiveCampaign\Ecom\Product\ProductPayloadBuilder;
use Mvx\ActiveCampaign\Ecom\Product\ProductRecordLoader;
use Mvx\ActiveCampaign\Subscriber\Product\ProductChangeSubscriber;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Product\Stock\StockAlteration;
use Shopware\Core\Content\Product\Stock\StockStorage;
use Shopware\Core\Content\Test\Product\ProductBuilder;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\SalesChannelApiTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\Stub\Framework\IdsCollection;
use Shopware\Core\Test\TestDefaults;

/**
 * Acceptance criteria of the product catalog against a fake Ecommerce GraphQL API: an active
 * product with image, price and URL; price and stock changes without a full resync; deactivated,
 * invisible, filtered and deleted products are hidden; the catalog channel, several connections
 * and variants.
 */
#[CoversClass(ProductPayloadBuilder::class)]
#[CoversClass(ProductRecordLoader::class)]
#[CoversClass(ProductBatchWriter::class)]
#[CoversClass(ProductDeleteReaction::class)]
#[CoversClass(DeleteProductsHandler::class)]
#[CoversClass(ProductChangeSubscriber::class)]
#[CoversClass(SyncRecordsHandler::class)]
final class ProductCatalogSyncTest extends TestCase
{
    use CatalogTestBehaviour;
    use ConnectionTestBehaviour;
    use EcomTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SalesChannelApiTestBehaviour;
    use SyncTestBehaviour;

    protected function setUp(): void
    {
        $this->setUpCatalog();
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testActiveProductIsSentWithImagePriceAndUrl(): void
    {
        $productId = $this->newCatalogProduct('ac-cat-' . substr(Uuid::randomHex(), 0, 6), 59.9);
        $this->runQueue();

        static::assertSame(['POST ecom/graphql'], $this->calls(), 'one upsert, nothing else');
        $product = $this->upsertOf($productId);
        static::assertSame(self::DEEP_DATA_ID, $product['legacyConnectionId']);
        static::assertSame($productId, $product['storeBaseProductId'], 'simple product: its own base product');
        static::assertSame(59.9, $product['variantPriceAmount']);
        static::assertSame('EUR', $product['variantPriceCurrency']);
        static::assertStringStartsWith('Runner ac-cat-', self::text($product['variantName'] ?? null));
        static::assertStringStartsWith($this->domainUrl() . '/shoes/runner-ac-cat-', self::text($product['variantUrl'] ?? null));
        static::assertIsArray($product['variantImages']);
        static::assertIsArray($product['variantImages'][0] ?? null);
        static::assertStringContainsString('media/ab/cd/ac-cat-', self::text($product['variantImages'][0]['url'] ?? null));
        static::assertSame(['IN_STOCK', false, true], [$product['stockStatus'], $product['isDeleted'], $product['isVisible']]);

        $state = $this->state(SyncEntity::Product, $productId, RemoteType::Product);
        static::assertSame(SyncStatus::Synced, $state?->status);
        static::assertSame($this->activeCampaign->products[self::DEEP_DATA_ID . ':' . $productId]['id'] ?? null, $state->remoteId, 'the ActiveCampaign product id');

        // the order line of the same product (11) uses the same id
        static::assertSame($productId, $product['storePrimaryId']);
    }

    public function testPriceChangeUpdatesOnlyThatProduct(): void
    {
        $changed = $this->newCatalogProduct('ac-pr1-' . substr(Uuid::randomHex(), 0, 6));
        $this->newCatalogProduct('ac-pr2-' . substr(Uuid::randomHex(), 0, 6));
        $this->runQueue();

        $this->repo('product')->update([[
            'id' => $changed,
            'price' => [['currencyId' => Defaults::CURRENCY, 'gross' => 39.0, 'net' => 32.77, 'linked' => false, 'listPrice' => ['currencyId' => Defaults::CURRENCY, 'gross' => 50.0, 'net' => 42.02, 'linked' => false]]],
        ]], Context::createDefaultContext());
        $this->runQueue();

        $upserts = $this->upserts();
        static::assertCount(1, $upserts, 'only the changed product, no full resync');
        static::assertSame([$changed, 39.0, true], [$upserts[0]['storePrimaryId'], $upserts[0]['variantPriceAmount'], $upserts[0]['isOnSale']]);
    }

    public function testStockChangeOfAnOrderUpdatesTheStockStatus(): void
    {
        $productId = $this->newCatalogProduct('ac-stk-' . substr(Uuid::randomHex(), 0, 6));
        $this->db()->executeStatement('UPDATE `product` SET `stock` = 2, `available_stock` = 2, `is_closeout` = 1 WHERE `id` = ?', [Uuid::fromHexToBytes($productId)]);
        $this->processor()->process(SyncEntity::Product, [$productId]);
        $this->runQueue();
        static::assertSame('IN_STOCK', $this->upsertOf($productId)['stockStatus']);

        $storage = static::getContainer()->get(StockStorage::class);
        static::assertInstanceOf(StockStorage::class, $storage);
        $storage->alter([new StockAlteration(Uuid::randomHex(), $productId, 0, 2)], Context::createDefaultContext());
        $this->runQueue();

        $upserts = $this->upserts();
        static::assertCount(1, $upserts);
        static::assertSame([$productId, 'OUT_OF_STOCK', false], [$upserts[0]['storePrimaryId'], $upserts[0]['stockStatus'], $upserts[0]['isBackordersAllowed']]);
    }

    public function testDeactivatedInvisibleAndFilteredProductsAreHiddenAndCanReturn(): void
    {
        $productId = $this->newCatalogProduct('ac-hide-' . substr(Uuid::randomHex(), 0, 6));
        $this->runQueue();
        $hidden = ['storePrimaryId' => $productId, 'legacyConnectionId' => self::DEEP_DATA_ID, 'isDeleted' => true, 'isVisible' => false];

        $this->repo('product')->update([['id' => $productId, 'active' => false]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame([$hidden], $this->upserts(), 'deactivated');

        $this->repo('product')->update([['id' => $productId, 'active' => true]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame([false, true], [$this->upsertOf($productId)['isDeleted'], $this->upsertOf($productId)['isVisible']], 'back again');

        $visibilityId = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `product_visibility` WHERE `product_id` = ?', [Uuid::fromHexToBytes($productId)]);
        static::assertIsString($visibilityId);
        $this->repo('product_visibility')->delete([['id' => $visibilityId]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame([$hidden], $this->upserts(), 'no longer visible in a channel of the connection');

        $this->repo('product_visibility')->create([['productId' => $productId, 'salesChannelId' => TestDefaults::SALES_CHANNEL, 'visibility' => 30]], Context::createDefaultContext());
        $this->runQueue();
        static::assertFalse($this->upsertOf($productId)['isDeleted']);

        $this->setCatalogOptions(['catalog_category_ids' => json_encode([Uuid::randomHex()])]);
        $this->processor()->process(SyncEntity::Product, [$productId]);
        $this->runQueue();
        static::assertSame([$hidden], $this->upserts(), 'outside the category filter');
    }

    public function testHiddenProductThatWasNeverSentCostsNoCall(): void
    {
        $ids = new IdsCollection();
        /** @var array<string, mixed> $product */
        $product = (new ProductBuilder($ids, 'ac-off-' . substr(Uuid::randomHex(), 0, 6)))->price(10)->visibility()->active(false)->build();
        $this->repo('product')->create([$product], Context::createDefaultContext());
        $this->runQueue();

        static::assertSame([], $this->calls());
    }

    public function testDeletedProductWithVariantsIsHidden(): void
    {
        $ids = new IdsCollection();
        /** @var array<string, mixed> $parent */
        $parent = (new ProductBuilder($ids, 'ac-shirt-' . substr(Uuid::randomHex(), 0, 6)))
            ->name('Shirt')
            ->price(20)
            ->visibility()
            ->variant((new ProductBuilder($ids, 'ac-shirt-red-' . substr(Uuid::randomHex(), 0, 6)))->option('red', 'colour')->stock(3)->build())
            ->variant((new ProductBuilder($ids, 'ac-shirt-blue-' . substr(Uuid::randomHex(), 0, 6)))->option('blue', 'colour')->stock(3)->build())
            ->build();
        $this->repo('product')->create([$parent], Context::createDefaultContext());
        $parentId = $ids->get(self::text($parent['productNumber'] ?? null));
        $this->runQueue();

        $variants = array_column($this->upserts(), 'storePrimaryId');
        sort($variants);
        static::assertCount(2, $variants, 'the variants, not the parent');
        static::assertNotContains($parentId, $variants);
        foreach ($variants as $variantId) {
            static::assertIsString($variantId);
            $product = $this->upsertOf($variantId);
            static::assertSame($parentId, $product['storeBaseProductId']);
            static::assertMatchesRegularExpression('/ – (red|blue)$/', self::text($product['variantName'] ?? null), 'name and option');
            static::assertSame('Shirt', $product['baseProductName']);
        }
        static::assertSame(0, $this->stateRows(SyncEntity::Product, $parentId), 'the parent is skipped before it is queued');
        $built = $this->service(PayloadFactory::class)->build(SyncEntity::Product, RemoteType::Product, [$parentId], $this->connectionEntity(), Context::createCLIContext());
        static::assertEquals(new SkipReason(SkipReason::VARIANT_PARENT), $built[$parentId] ?? null);

        $this->repo('product')->delete([['id' => $parentId]], Context::createDefaultContext());
        $this->runQueue();

        $hidden = $this->upserts();
        usort($hidden, static fn (array $a, array $b): int => self::text($a['storePrimaryId'] ?? null) <=> self::text($b['storePrimaryId'] ?? null));
        static::assertSame(array_map(static fn (mixed $id): array => ['storePrimaryId' => $id, 'legacyConnectionId' => self::DEEP_DATA_ID, 'isDeleted' => true, 'isVisible' => false], $variants), $hidden, 'one request for both variants');
        static::assertCount(1, $this->calls());
    }

    public function testCatalogChannelDecidesCurrencyAndUrl(): void
    {
        $currencyId = $this->plnCurrency();
        $plnChannel = Uuid::randomHex();
        $this->createSalesChannel([
            'id' => $plnChannel,
            'currencyId' => $currencyId,
            'currencies' => [['id' => $currencyId], ['id' => Defaults::CURRENCY]],
            'domains' => [[
                'languageId' => Defaults::LANGUAGE_SYSTEM,
                'currencyId' => $currencyId,
                'snippetSetId' => $this->snippetSetId(),
                'url' => 'https://pln-' . substr($plnChannel, 0, 8) . '.example.com',
            ]],
        ]);
        $this->db()->executeStatement('INSERT INTO `activecampaign_connection_sales_channel` (`connection_id`, `sales_channel_id`) VALUES (?, ?)', [Uuid::fromHexToBytes($this->connectionId), Uuid::fromHexToBytes($plnChannel)]);
        $productId = $this->newCatalogProduct('ac-pln-' . substr(Uuid::randomHex(), 0, 6), 40.0);
        $this->repo('product')->update([[
            'id' => $productId,
            'price' => [
                ['currencyId' => Defaults::CURRENCY, 'gross' => 40.0, 'net' => 33.61, 'linked' => false],
                ['currencyId' => $currencyId, 'gross' => 170.0, 'net' => 142.86, 'linked' => false],
            ],
            'visibilities' => [['salesChannelId' => $plnChannel, 'visibility' => 30]],
        ]], Context::createDefaultContext());
        $this->resetCatalog();
        $this->runQueue();
        static::assertSame(['EUR', 40.0], [$this->upsertOf($productId)['variantPriceCurrency'], $this->upsertOf($productId)['variantPriceAmount']], 'default: the first assigned channel');

        $this->setCatalogOptions(['catalog_sales_channel_id' => Uuid::fromHexToBytes($plnChannel)]);
        $this->processor()->process(SyncEntity::Product, [$productId]);
        $this->runQueue();
        $product = $this->upsertOf($productId);
        static::assertSame(['PLN', 170.0], [$product['variantPriceCurrency'], $product['variantPriceAmount']]);
        static::assertStringStartsWith('https://pln-' . substr($plnChannel, 0, 8) . '.example.com/', self::text($product['variantUrl'] ?? null));
        static::assertCount(1, $this->activeCampaign->products, 'still one ActiveCampaign product');
    }

    public function testEveryConnectionGetsTheProductWithItsOwnDeepDataConnection(): void
    {
        [, $second] = $this->salesChannelIds(2);
        $host = 'catalog-' . substr(Uuid::randomHex(), 0, 12) . '.api-us1.com';
        $this->activeCampaign->account($host, 'token-of-the-second-catalog-account');
        $other = $this->saveConnection(['apiUrl' => 'https://' . $host, 'apiKey' => 'token-of-the-second-catalog-account', 'salesChannelIds' => [$second]]);
        $this->setModuleToggles($other, ['contacts' => false, 'deepData' => true, 'productCatalog' => true]);
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `deep_data_connection_id` = 200 WHERE `id` = ?', [Uuid::fromHexToBytes($other)]);
        $this->resetCatalog();

        $productId = $this->newCatalogProduct('ac-two-' . substr(Uuid::randomHex(), 0, 6));
        $this->repo('product')->update([['id' => $productId, 'visibilities' => [['salesChannelId' => $second, 'visibility' => 30]]]], Context::createDefaultContext());
        $this->runQueue();

        static::assertArrayHasKey(self::DEEP_DATA_ID . ':' . $productId, $this->activeCampaign->products);
        static::assertArrayHasKey('200:' . $productId, $this->activeCampaign->products);
        static::assertSame(200, $this->upserts($host)[0]['legacyConnectionId'] ?? null);
    }

    private function connectionEntity(): ConnectionEntity
    {
        $connection = $this->service(ConnectionResolver::class)->get($this->connectionId, Context::createCLIContext());
        static::assertInstanceOf(ConnectionEntity::class, $connection);

        return $connection;
    }

    private function plnCurrency(): string
    {
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `currency` WHERE `iso_code` = ?', ['PLN']);
        if (\is_string($id)) {
            return $id;
        }
        $id = Uuid::randomHex();
        $this->repo('currency')->create([[
            'id' => $id,
            'isoCode' => 'PLN',
            'factor' => 4.3,
            'symbol' => 'zł',
            'shortName' => 'PLN',
            'name' => 'Złoty',
            'itemRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true],
            'totalRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true],
        ]], Context::createDefaultContext());

        return $id;
    }

    private function snippetSetId(): string
    {
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `snippet_set` ORDER BY `iso` = \'en-GB\' DESC LIMIT 1');
        static::assertIsString($id);

        return $id;
    }

    private function domainUrl(): string
    {
        $url = $this->db()->fetchOne(
            'SELECT `url` FROM `sales_channel_domain` WHERE `sales_channel_id` = ? AND `language_id` = ? ORDER BY `currency_id` = ? DESC, `created_at`, `url` LIMIT 1',
            [Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL), Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM), Uuid::fromHexToBytes(Defaults::CURRENCY)],
        );
        static::assertIsString($url);

        return rtrim($url, '/');
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
