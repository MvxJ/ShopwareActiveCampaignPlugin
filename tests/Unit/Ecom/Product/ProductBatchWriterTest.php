<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Ecom\Product;

use Mvx\ActiveCampaign\Api\Exception\GraphQlException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Ecom\Product\ProductBatchWriter;
use Mvx\ActiveCampaign\Ecom\Product\ProductMutation;
use Mvx\ActiveCampaign\Sync\Engine\BatchRecord;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(ProductBatchWriter::class)]
#[CoversClass(ProductMutation::class)]
final class ProductBatchWriterTest extends TestCase
{
    public function testOneRequestPerChunkWithRemoteIdsFromTheResponse(): void
    {
        $env = (new ApiTestEnvironment())->respondWith(self::echoing());
        $records = self::records(5);

        $results = (new ProductBatchWriter(2))->writeMany($env->client(), new ConnectionEntity(), $records);

        static::assertCount(3, $env->requests, '2 + 2 + 1');
        static::assertSame(ProductMutation::OPERATION, $env->requestBody()['operationName'] ?? null);
        $products = self::products($env, 0);
        static::assertIsArray($products);
        static::assertSame(['storePrimaryId' => 'p0', 'legacyConnectionId' => 7, 'variantName' => 'Product 0'], $products[0]);
        static::assertEquals(new WriteResult('ac-p4', [ProductBatchWriter::SENT_REF => true]), $results['p4']);
        static::assertCount(5, $results);
    }

    public function testChunksAreSplitBeforeTheBodyLimit(): void
    {
        $records = [];
        foreach (range(0, 5) as $i) {
            $records['p' . $i] = new BatchRecord(self::key('p' . $i), ['storePrimaryId' => 'p' . $i, 'baseProductDescription' => str_repeat('x', 150_000)], null);
        }

        $chunks = (new ProductBatchWriter(50))->chunks($records);

        static::assertSame([2, 2, 2], array_map('count', $chunks));
        static::assertCount(1, (new ProductBatchWriter(1000))->chunks(self::records(100)), 'at most 100 per request');
        static::assertCount(2, (new ProductBatchWriter(1000))->chunks(self::records(101)));
    }

    public function testValidationErrorIsBisectedToTheFailingProduct(): void
    {
        $env = (new ApiTestEnvironment())->respondWith(self::echoing('p2'));

        $results = (new ProductBatchWriter(50))->writeMany($env->client(), new ConnectionEntity(), self::records(4));

        static::assertInstanceOf(GraphQlException::class, $results['p2']);
        foreach (['p0', 'p1', 'p3'] as $id) {
            static::assertInstanceOf(WriteResult::class, $results[$id], $id);
        }
        // [0..3] fails, [0,1] ok, [2,3] fails, [2] fails, [3] ok
        static::assertCount(5, $env->requests);
    }

    public function testRateLimitFailsTheChunkAndTheFollowingChunksWithoutSendingThem(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            self::response(['data' => ['bulkUpsertProducts' => [['id' => '1', 'storePrimaryId' => 'p0']]]]),
            self::response(['errors' => [['message' => 'slow down', 'extensions' => ['code' => 'THROTTLED']]]]),
        );

        $results = (new ProductBatchWriter(1))->writeMany($env->client(), new ConnectionEntity(), self::records(4));

        static::assertCount(2, $env->requests);
        static::assertEquals(new WriteResult('1', [ProductBatchWriter::SENT_REF => true]), $results['p0']);
        foreach (['p1', 'p2', 'p3'] as $id) {
            static::assertInstanceOf(RateLimitedException::class, $results[$id], $id);
        }
    }

    public function testHiddenProductsThatNeverReachedActiveCampaignAreNotSent(): void
    {
        $env = (new ApiTestEnvironment())->respondWith(self::echoing());
        $hidden = ProductMutation::hidden('p0', 7);
        $synced = self::state('p1', ['sent' => true]);

        $results = (new ProductBatchWriter(50))->writeMany($env->client(), new ConnectionEntity(), [
            'p0' => new BatchRecord(self::key('p0'), $hidden, null),
            'p1' => new BatchRecord(self::key('p1'), ProductMutation::hidden('p1', 7), $synced),
        ]);

        static::assertEquals(new WriteResult(null), $results['p0']);
        static::assertInstanceOf(WriteResult::class, $results['p1']);
        static::assertCount(1, $env->requests);
        static::assertSame(
            [['storePrimaryId' => 'p1', 'legacyConnectionId' => 7, 'isDeleted' => true, 'isVisible' => false]],
            self::products($env),
            'the internal marker is not sent',
        );
    }

    /**
     * @return non-empty-array<string, BatchRecord>
     */
    private static function records(int $count): array
    {
        $records = [];
        for ($i = 0; $i < $count; ++$i) {
            $records['p' . $i] = new BatchRecord(self::key('p' . $i), ['storePrimaryId' => 'p' . $i, 'legacyConnectionId' => 7, 'variantName' => 'Product ' . $i], null);
        }

        \assert($records !== []);

        return $records;
    }

    /**
     * @return list<mixed>|null products of the last request
     */
    private static function products(ApiTestEnvironment $env, int $index = -1): ?array
    {
        $body = $env->requestBody($index < 0 ? \count($env->requests) - 1 : $index);
        $variables = $body['variables'] ?? null;
        $products = \is_array($variables) ? ($variables['products'] ?? null) : null;

        return \is_array($products) ? array_values($products) : null;
    }

    private static function key(string $id): SyncStateKey
    {
        return new SyncStateKey(SyncEntity::Product, $id, 'c1', RemoteType::Product);
    }

    /**
     * @param array<string, mixed> $refs
     */
    private static function state(string $id, array $refs): SyncStateRecord
    {
        return new SyncStateRecord('s' . $id, SyncEntity::Product, $id, 'c1', RemoteType::Product, null, $refs, 'hash', null, SyncStatus::Synced, 0, null, null, null, null);
    }

    /**
     * Answers every request with the sent products (id "ac-<storePrimaryId>"); a request that
     * contains $failing is answered with a GraphQL validation error.
     *
     * @return \Closure(mixed): MockResponse
     */
    private static function echoing(?string $failing = null): \Closure
    {
        return static function (mixed $body) use ($failing): MockResponse {
            $variables = \is_array($body) ? ($body['variables'] ?? null) : null;
            $products = \is_array($variables) && \is_array($variables['products'] ?? null) ? $variables['products'] : [];
            $ids = array_map(static fn (mixed $product): string => \is_array($product) && \is_string($product['storePrimaryId'] ?? null) ? $product['storePrimaryId'] : '', $products);
            if ($failing !== null && \in_array($failing, $ids, true)) {
                return self::response(['errors' => [['message' => 'Invalid product ' . $failing, 'extensions' => ['code' => 'BAD_USER_INPUT']]]]);
            }

            return self::response(['data' => ['bulkUpsertProducts' => array_map(static fn (string $id): array => ['id' => 'ac-' . $id, 'storePrimaryId' => $id], $ids)]]);
        };
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function response(array $body): MockResponse
    {
        return ApiTestEnvironment::json($body);
    }
}
