<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Webhook;

use Mvx\ActiveCampaign\Api\Resource\Webhook\Webhook;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Connection\Removal\WebhookCleanup;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use Mvx\ActiveCampaign\Webhook\Setup\WebhookDefinition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebhookCleanup::class)]
#[CoversClass(WebhookDefinition::class)]
final class WebhookCleanupTest extends TestCase
{
    private const ID = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testDeletesOnlyTheWebhooksOfTheConnection(): void
    {
        $env = (new ApiTestEnvironment())
            ->queue(ApiTestEnvironment::json(['webhooks' => [
                self::webhook(1, 'https://shop.example/api/mvx-active-campaign/webhook/' . self::ID . '/t1'),
                self::webhook(2, 'https://shop.example/api/mvx-active-campaign/webhook/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb/t2'),
                self::webhook(3, 'https://zapier.example/hook'),
                self::webhook(4, 'https://old.example/api/mvx-active-campaign/webhook/' . self::ID . '/t0'),
            ], 'meta' => ['total' => '4']]))
            ->queue(ApiTestEnvironment::json([]))
            ->queue(ApiTestEnvironment::json(['message' => 'No Result found'], 404));

        static::assertTrue((new WebhookCleanup())->cleanUp(self::connection(), $env->client()));
        static::assertSame(['GET', 'DELETE', 'DELETE'], array_column($env->requests, 'method'));
        static::assertStringEndsWith('/api/3/webhooks/1', $env->requests[1]['url']);
        static::assertStringEndsWith('/api/3/webhooks/4', $env->requests[2]['url']);
    }

    public function testNothingToDelete(): void
    {
        $env = (new ApiTestEnvironment())->queue(ApiTestEnvironment::json(['webhooks' => [], 'meta' => ['total' => '0']]));

        static::assertFalse((new WebhookCleanup())->cleanUp(self::connection(), $env->client()));
        static::assertCount(1, $env->requests);
    }

    public function testDefinitionComparesUrlEventsAndSourcesButNeverTheApiSource(): void
    {
        $definition = new WebhookDefinition('Shopware: Shop', 'https://shop.example/api/mvx-active-campaign/webhook/' . self::ID . '/t1', ['unsubscribe', 'subscribe'], 't1');
        $payload = $definition->payload()->toArray()['webhook'];

        static::assertSame(['public', 'admin', 'system'], $payload['sources'], 'never api');
        static::assertSame([['name' => 'X-Mvx-Signature', 'value' => hash_hmac('sha256', 'signature', 't1'), 'is_signature' => true]], $payload['headers']);
        static::assertTrue($definition->matches(Webhook::fromArray(['name' => 'Shopware: Shop'] + self::webhook(1, $definition->url, ['subscribe', 'unsubscribe'], ['system', 'public', 'admin']))));
        static::assertFalse($definition->matches(Webhook::fromArray(['name' => 'Shopware: Shop'] + self::webhook(1, $definition->url . 'x'))));
        static::assertFalse($definition->matches(Webhook::fromArray(['name' => 'Shopware: Shop'] + self::webhook(1, $definition->url, ['subscribe']))));
    }

    /**
     * @param list<string> $events
     * @param list<string> $sources
     *
     * @return array<string, mixed>
     */
    private static function webhook(int $id, string $url, array $events = ['unsubscribe'], array $sources = ['public', 'admin', 'system']): array
    {
        return ['id' => (string) $id, 'name' => 'Hook ' . $id, 'url' => $url, 'events' => $events, 'sources' => $sources, 'listid' => '0'];
    }

    private static function connection(): ConnectionEntity
    {
        $connection = new ConnectionEntity();
        $connection->setId(self::ID);

        return $connection;
    }
}
