<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\Resource;

use Mvx\ActiveCampaign\Api\RateLimit\RateLimitBucket;
use Mvx\ActiveCampaign\Api\Resource\BulkImport\BulkContact;
use Mvx\ActiveCampaign\Api\Resource\BulkImport\BulkImportClient;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BulkImportClient::class)]
final class BulkImportClientTest extends TestCase
{
    public function testSplitsAt250Contacts(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            ApiTestEnvironment::json(['success' => 1, 'queued_contacts' => 250, 'batchId' => 'b1']),
            ApiTestEnvironment::json(['success' => 1, 'queued_contacts' => 250, 'batchId' => 'b2']),
            ApiTestEnvironment::json(['success' => 1, 'queued_contacts' => 1, 'batchId' => 'b3']),
        );

        $result = $env->client()->bulkImport()->import(self::contacts(501));

        static::assertSame(['b1', 'b2', 'b3'], $result->batchIds);
        static::assertSame(501, $result->queuedContacts);
        static::assertTrue($result->success);
        static::assertSame(250, self::contactCount($env, 0));
        static::assertSame(1, self::contactCount($env, 2));
    }

    public function testSplitsAtByteLimit(): void
    {
        $env = new ApiTestEnvironment();
        $client = new BulkImportClient($env->rest(), 250, 2_000);
        $contacts = array_map(
            static fn (int $i): BulkContact => new BulkContact('contact' . $i . '@example.com', str_repeat('x', 150)),
            range(1, 30),
        );

        $chunks = $client->chunks($contacts);

        static::assertGreaterThan(1, \count($chunks));
        static::assertSame(30, array_sum(array_map('count', $chunks)));
        foreach ($chunks as $chunk) {
            static::assertLessThanOrEqual(2_000, \strlen(json_encode(['contacts' => $chunk], \JSON_THROW_ON_ERROR)));
        }
    }

    public function testRealLimitsKeepBodiesBelow400000Bytes(): void
    {
        $env = new ApiTestEnvironment();
        $contacts = array_map(
            static fn (int $i): BulkContact => new BulkContact('contact' . $i . '@example.com', str_repeat('y', 2_000)),
            range(1, 250),
        );

        $chunks = $env->client()->bulkImport()->chunks($contacts, true, ['url' => 'https://shop.example/callback']);

        static::assertCount(2, $chunks);
        foreach ($chunks as $chunk) {
            $body = ['contacts' => $chunk, 'exclude_automations' => true, 'callback' => ['url' => 'https://shop.example/callback']];
            static::assertLessThan(400_000, \strlen(json_encode($body, \JSON_THROW_ON_ERROR)));
        }
    }

    public function testSingleContactUsesItsOwnBucket(): void
    {
        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json(['success' => 1, 'queued_contacts' => 1, 'batchId' => 'b']));
        $bulk = $env->client()->bulkImport();

        $bulk->import(self::contacts(1));
        $bulk->import(self::contacts(1));
        $single = $env->requests[1]['time'] - $env->requests[0]['time'];

        $multiEnv = new ApiTestEnvironment();
        $multiEnv->always(ApiTestEnvironment::json(['success' => 1, 'queued_contacts' => 2, 'batchId' => 'b']));
        $multiEnv->client()->bulkImport()->import(self::contacts(2));
        $multiEnv->client()->bulkImport()->import(self::contacts(2));
        $multi = $multiEnv->requests[1]['time'] - $multiEnv->requests[0]['time'];

        $limiter = $env->rateLimiter;
        static::assertEqualsWithDelta($limiter->intervalSeconds(RateLimitBucket::BulkImportSingle), $single, 0.001);
        static::assertEqualsWithDelta($limiter->intervalSeconds(RateLimitBucket::BulkImportMulti), $multi, 0.001);
    }

    public function testRejectsAContactThatIsTooLarge(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new BulkImportClient((new ApiTestEnvironment())->rest(), 250, 100))->chunks([new BulkContact('a@example.com', str_repeat('x', 200))]);
    }

    private static function contactCount(ApiTestEnvironment $env, int $request): int
    {
        $contacts = $env->requestBody($request)['contacts'] ?? null;

        return \is_array($contacts) ? \count($contacts) : 0;
    }

    /**
     * @return list<BulkContact>
     */
    private static function contacts(int $count): array
    {
        return array_map(static fn (int $i): BulkContact => new BulkContact('contact' . $i . '@example.com'), range(1, $count));
    }
}
