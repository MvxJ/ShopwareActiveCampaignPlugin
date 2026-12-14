<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Sync\Queue;

use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataMessage;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\ActiveCampaignMessageInterface;
use Mvx\ActiveCampaign\Sync\Queue\BulkImportStatusMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkSyncMessage;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\SyncContactMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncOrderMessage;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

#[CoversClass(AbstractSyncRecordsMessage::class)]
#[CoversClass(BulkSyncMessage::class)]
final class MessagesTest extends TestCase
{
    public function testRecordMessagesCarryUniqueIdsWithinTheLimit(): void
    {
        $message = new SyncContactMessage('c1', SyncEntity::NewsletterRecipient, ['a', 'b', 'a']);

        static::assertSame(['a', 'b'], $message->entityIds);
        static::assertSame(RemoteType::Contact, $message::remoteType());
        static::assertSame(Lane::Live, $message->lane);
        static::assertContains(AsyncMessageInterface::class, class_implements(ActiveCampaignMessageInterface::class), 'never handled synchronously');

        $next = $message->withIds(['c'], 3);
        static::assertSame(['c'], $next->entityIds);
        static::assertSame(3, $next->rateLimitDeferrals);
        static::assertSame(SyncEntity::NewsletterRecipient, $next->entity);
    }

    public function testTooManyIdsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SyncOrderMessage('c1', SyncEntity::Order, array_map('strval', range(1, 51)));
    }

    public function testEmptyMessageIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new BulkSyncMessage('c1', SyncEntity::Customer, RemoteType::Contact, []);
    }

    public function testWrongEntityIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SyncOrderMessage('c1', SyncEntity::Customer, ['a']);
    }

    public function testMessagesSurviveThePhpSerializer(): void
    {
        $serializer = new PhpSerializer();
        foreach ([
            new SyncContactMessage('c1', SyncEntity::Customer, ['a'], Lane::Bulk, 2),
            new BulkSyncMessage('c1', SyncEntity::Customer, RemoteType::Contact, ['a', 'b']),
            new BulkImportStatusMessage('c1', SyncEntity::Customer, RemoteType::Contact, '7', ['a' => 'hash'], 1_700_000_000),
            new RefreshMetadataMessage('c1', 2),
        ] as $message) {
            $decoded = $serializer->decode($serializer->encode(new Envelope($message, [new DelayStamp(5000)])));
            static::assertEquals($message, $decoded->getMessage());
            static::assertSame(5000, $decoded->last(DelayStamp::class)?->getDelay());
        }
    }
}
