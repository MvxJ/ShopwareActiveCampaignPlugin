<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Sync\Queue;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Engine\BulkOutcome;
use Mvx\ActiveCampaign\Sync\Engine\BulkWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\SyncProcessorRegistry;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkSyncMessage;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Queue\SyncContactMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\Queue\SyncEcomCustomerMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncOrderMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncProductMessage;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

#[CoversClass(SyncDispatcher::class)]
final class SyncDispatcherTest extends TestCase
{
    public function testLiveRecordsAreChunkedAndDebounced(): void
    {
        $bus = new RecordingBus();
        $ids = self::ids(120);

        $count = (new SyncDispatcher($bus, new SyncProcessorRegistry([], []), 5))->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, 'c1', $ids);

        static::assertSame(3, $count);
        static::assertCount(3, $bus->envelopes);
        static::assertSame([50, 50, 20], array_map(static function ($envelope): int {
            $message = $envelope->getMessage();
            static::assertInstanceOf(SyncContactMessage::class, $message);
            static::assertSame(Lane::Live, $message->lane);
            static::assertSame(5000, $envelope->last(DelayStamp::class)?->getDelay());
            static::assertNull($envelope->last(TransportNamesStamp::class), 'live messages use the routing');

            return \count($message->entityIds);
        }, $bus->envelopes));
    }

    public function testMessageClassPerRemoteType(): void
    {
        $bus = new RecordingBus();
        $dispatcher = new SyncDispatcher($bus, new SyncProcessorRegistry([], []), 0);

        $dispatcher->dispatchRecords(SyncEntity::Customer, RemoteType::EcomCustomer, 'c1', ['a']);
        $dispatcher->dispatchRecords(SyncEntity::Order, RemoteType::EcomOrder, 'c1', ['a']);
        $dispatcher->dispatchRecords(SyncEntity::Product, RemoteType::Product, 'c1', ['a']);
        $dispatcher->dispatchRecords(SyncEntity::NewsletterRecipient, RemoteType::Contact, 'c1', ['a']);

        static::assertSame(
            [SyncEcomCustomerMessage::class, SyncOrderMessage::class, SyncProductMessage::class, SyncContactMessage::class],
            array_map(static fn ($envelope): string => $envelope->getMessage()::class, $bus->envelopes),
        );
        static::assertNull($bus->envelopes[0]->last(DelayStamp::class), 'no delay without debounce');
        static::assertFalse(SyncDispatcher::supports(RemoteType::Deal));

        $this->expectException(\InvalidArgumentException::class);
        $dispatcher->dispatchRecords(SyncEntity::Order, RemoteType::Contact, 'c1', ['a']);
    }

    public function testBulkLaneUsesTheBulkTransportAndBulkWriter(): void
    {
        $bus = new RecordingBus();
        (new SyncDispatcher($bus, new SyncProcessorRegistry([], []), 5))->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, 'c1', self::ids(60), Lane::Bulk);

        static::assertCount(2, $bus->envelopes, 'record messages without a bulk writer');
        static::assertSame([QueueName::BULK], $bus->envelopes[0]->last(TransportNamesStamp::class)?->getTransportNames());
        static::assertNull($bus->envelopes[0]->last(DelayStamp::class), 'bulk is not debounced');

        $bus = new RecordingBus();
        $registry = new SyncProcessorRegistry([], [], [self::bulkWriter()]);
        static::assertSame(3, (new SyncDispatcher($bus, $registry, 5))->dispatchRecords(SyncEntity::Customer, RemoteType::Contact, 'c1', self::ids(1200), Lane::Bulk));
        static::assertInstanceOf(BulkSyncMessage::class, $bus->envelopes[0]->getMessage());
        static::assertCount(500, $bus->envelopes[0]->getMessage()->entityIds);
        static::assertSame([QueueName::BULK], $bus->envelopes[2]->last(TransportNamesStamp::class)?->getTransportNames());
    }

    public function testOperationMessagesAreLive(): void
    {
        $bus = new RecordingBus();
        (new SyncDispatcher($bus, new SyncProcessorRegistry([], []), 5))->dispatch(new RefreshMetadataMessage('c1'), 1500);

        static::assertSame(1500, $bus->envelopes[0]->last(DelayStamp::class)?->getDelay());
        static::assertNull($bus->envelopes[0]->last(TransportNamesStamp::class));
    }

    /**
     * @return list<string>
     */
    private static function ids(int $count): array
    {
        return array_map(static fn (int $i): string => md5((string) $i), range(1, $count));
    }

    private static function bulkWriter(): BulkWriterInterface
    {
        return new class() implements BulkWriterInterface {
            public function entity(): SyncEntity
            {
                return SyncEntity::Customer;
            }

            public function remoteType(): RemoteType
            {
                return RemoteType::Contact;
            }

            public function submit(ActiveCampaignClient $client, ConnectionEntity $connection, array $payloads): array
            {
                return [];
            }

            public function resolve(ActiveCampaignClient $client, string $connectionId, string $batchId, array $entityIds): ?BulkOutcome
            {
                return null;
            }
        };
    }
}
