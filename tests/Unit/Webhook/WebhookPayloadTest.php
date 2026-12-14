<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Webhook;

use Mvx\ActiveCampaign\Tests\Fixtures\Webhook\WebhookFixtures;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @todo sandbox: the fixtures follow the documentation, not captured deliveries.
 */
#[CoversClass(WebhookPayload::class)]
final class WebhookPayloadTest extends TestCase
{
    #[DataProvider('types')]
    public function testEveryFixtureIsParsed(string $type): void
    {
        $payload = WebhookPayload::fromArray(WebhookFixtures::data($type, '501', 'Anna@Example.com'));

        static::assertSame($type, $payload->type);
        static::assertTrue($payload->isSupported());
        static::assertSame('501', $payload->contactId);
        static::assertSame('anna@example.com', $payload->email, 'lowercased');
        static::assertNotNull($payload->source);
        static::assertSame('UTC', $payload->occurredAt?->getTimezone()->getName());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function types(): iterable
    {
        foreach (WebhookFixtures::types() as $type) {
            yield $type => [$type];
        }
    }

    public function testFieldsTagsListAndDateAreRead(): void
    {
        $update = WebhookPayload::fromArray(WebhookFixtures::data('update', fieldId: '12'));
        static::assertSame(['12' => 'Gold', 'birthday' => '1990-04-01'], $update->fields);
        static::assertSame(['vip', 'gold'], $update->tags);
        static::assertSame('Annabelle', $update->standardField('first_name'));
        static::assertSame('2026-12-14T16:25:00+00:00', $update->occurredAt?->format(\DATE_ATOM));

        $unsubscribe = WebhookPayload::fromArray(WebhookFixtures::data('unsubscribe'));
        static::assertSame('7', $unsubscribe->listId);
        static::assertSame('public', $unsubscribe->source);

        static::assertSame('hard', WebhookPayload::fromArray(WebhookFixtures::data('bounce'))->bounceType);
        static::assertSame('gold', WebhookPayload::fromArray(WebhookFixtures::data('contact_tag_added'))->tag);
    }

    public function testUnknownTypesAndMissingDatesAreTolerated(): void
    {
        $payload = WebhookPayload::fromArray(['type' => 'open', 'date_time' => 'yesterday-ish', 'contact' => 'x']);

        static::assertFalse($payload->isSupported());
        static::assertNull($payload->occurredAt);
        static::assertNull($payload->contactId);
        static::assertSame('2026-01-02 03:04:05', WebhookPayload::fromArray(['date_time' => '2026-01-02 03:04:05'])->occurredAt?->format('Y-m-d H:i:s'), 'no offset: UTC');
    }
}
