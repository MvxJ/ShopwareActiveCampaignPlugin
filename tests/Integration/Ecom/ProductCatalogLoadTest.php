<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Ecom;

use Doctrine\DBAL\ArrayParameterType;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Ecom\Product\ProductBatchWriter;
use Mvx\ActiveCampaign\Ecom\Product\ProductPayloadBuilder;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignProductIndexer;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Full catalog sync of many products (MVX_CATALOG_LOAD_PRODUCTS, default 5,000) while the fake
 * answers every 20th request with a rate limit (alternating HTTP 429 with Retry-After and a
 * THROTTLED GraphQL error): everything is synced, nothing fails, about one request per 50 products
 * and a constant number of queries per batch.
 */
#[CoversClass(ProductPayloadBuilder::class)]
#[CoversClass(ProductBatchWriter::class)]
final class ProductCatalogLoadTest extends TestCase
{
    use CatalogTestBehaviour;
    use ConnectionTestBehaviour;
    use EcomTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    protected function setUp(): void
    {
        $this->setUpCatalog();
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testFullSyncWithRateLimitsSyncsEveryProduct(): void
    {
        $count = (int) (getenv('MVX_CATALOG_LOAD_PRODUCTS') ?: 5000);
        $ids = $this->insertProducts($count);
        $faults = 0;
        $this->activeCampaign->graphQlFault = static function (int $call) use (&$faults): ?MockResponse {
            if ($call % 20 !== 0) {
                return null;
            }
            ++$faults;

            return $faults % 2 === 1
                ? new MockResponse('{"message":"Too many requests"}', ['http_code' => 429, 'response_headers' => ['content-type' => 'application/json', 'retry-after' => '1']])
                : FakeActiveCampaign::json(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]]);
        };

        $started = microtime(true);
        $this->fullIndexing();
        $indexed = microtime(true) - $started;
        $this->runQueue(5000);
        $seconds = microtime(true) - $started;

        $statuses = $this->db()->fetchAllKeyValue(
            'SELECT `status`, COUNT(*) FROM `activecampaign_sync_state` WHERE `connection_id` = :connection AND `remote_type` = \'product\' AND `product_id` IN (:ids) GROUP BY `status`',
            ['connection' => Uuid::fromHexToBytes($this->connectionId), 'ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY],
        );
        static::assertEquals(['synced' => $count], $statuses, 'all synced, none failed');
        static::assertGreaterThan(0, $faults, 'rate limits were injected');
        $visible = \count(array_filter($this->activeCampaign->products, static fn (array $product): bool => ($product['isDeleted'] ?? null) === false && \is_float($product['variantPriceAmount'] ?? null)));
        static::assertGreaterThanOrEqual($count, $visible, 'every product is in the catalog with its price');
        static::assertLessThanOrEqual((int) ceil($visible / 50) + 2 * $faults + 5, $this->activeCampaign->graphQlCalls, 'about one request per 50 products');
        fwrite(\STDERR, \sprintf("\n%d products: %d requests, %d injected rate limits, %.1f s (indexing %.1f s)\n", $count, $this->activeCampaign->graphQlCalls, $faults, $seconds, $indexed));
    }

    /**
     * What `dal:refresh:index --only=activecampaign.product` does, without the core queue.
     */
    private function fullIndexing(): void
    {
        $indexer = $this->registry()->getIndexer(ActiveCampaignProductIndexer::NAME);
        static::assertNotNull($indexer);
        $offset = null;
        while (($message = $indexer->iterate($offset)) !== null) {
            $indexer->handle($message);
            $offset = $message->getOffset();
        }
    }

    public function testQueriesPerBatchAreConstant(): void
    {
        $ids = $this->insertProducts(50);
        $connection = $this->service(ConnectionResolver::class)->get($this->connectionId, Context::createCLIContext());
        static::assertInstanceOf(ConnectionEntity::class, $connection);
        $factory = $this->service(PayloadFactory::class);
        $factory->build(SyncEntity::Product, RemoteType::Product, \array_slice($ids, 0, 1), $connection, Context::createCLIContext());

        $before = $this->queryCount();
        $factory->build(SyncEntity::Product, RemoteType::Product, \array_slice($ids, 0, 5), $connection, Context::createCLIContext());
        $five = $this->queryCount() - $before;
        $before = $this->queryCount();
        $built = $factory->build(SyncEntity::Product, RemoteType::Product, $ids, $connection, Context::createCLIContext());
        $fifty = $this->queryCount() - $before;

        static::assertCount(50, $built);
        static::assertLessThanOrEqual($five + 2, $fifty, \sprintf('5 products: %d queries, 50 products: %d queries', $five, $fifty));
    }

    /**
     * Simple products visible in the test sales channel, inserted with plain SQL (fast; the
     * full reindex finds them).
     *
     * @return list<string>
     */
    private function insertProducts(int $count): array
    {
        $tax = $this->db()->fetchOne('SELECT `id` FROM `tax` ORDER BY `tax_rate` DESC LIMIT 1');
        static::assertIsString($tax);
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $channel = Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL);
        $language = Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM);
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $prefix = substr(Uuid::randomHex(), 0, 8);

        $ids = [];
        foreach (array_chunk(range(1, $count), 500) as $chunk) {
            $products = $translations = $visibilities = [];
            foreach ($chunk as $number) {
                $id = Uuid::randomHex();
                $ids[] = $id;
                $bytes = Uuid::fromHexToBytes($id);
                $gross = 10 + $number % 90;
                $price = json_encode(['c' . Defaults::CURRENCY => ['currencyId' => Defaults::CURRENCY, 'gross' => $gross, 'net' => round($gross / 1.19, 2), 'linked' => false]], \JSON_THROW_ON_ERROR);
                // `visibilities`: the owner of the inherited association (written by the DAL otherwise)
                array_push($products, $bytes, $live, 'LOAD-' . $prefix . '-' . $number, $tax, $price, $now, $bytes);
                array_push($translations, $bytes, $live, $language, 'Load product ' . $number, $now);
                array_push($visibilities, Uuid::randomBytes(), $bytes, $live, $channel, $now);
            }
            $rows = \count($chunk);
            $this->db()->executeStatement(
                'INSERT INTO `product` (`id`, `version_id`, `product_number`, `tax_id`, `price`, `created_at`, `stock`, `available_stock`, `available`, `active`, `is_closeout`, `child_count`, `visibilities`)
                 VALUES ' . implode(',', array_fill(0, $rows, '(?, ?, ?, ?, ?, ?, 10, 10, 1, 1, 0, 0, ?)')),
                $products,
            );
            $this->db()->executeStatement(
                'INSERT INTO `product_translation` (`product_id`, `product_version_id`, `language_id`, `name`, `created_at`) VALUES ' . implode(',', array_fill(0, $rows, '(?, ?, ?, ?, ?)')),
                $translations,
            );
            $this->db()->executeStatement(
                'INSERT INTO `product_visibility` (`id`, `product_id`, `product_version_id`, `sales_channel_id`, `visibility`, `created_at`) VALUES ' . implode(',', array_fill(0, $rows, '(?, ?, ?, ?, 30, ?)')),
                $visibilities,
            );
        }

        return $ids;
    }
}
