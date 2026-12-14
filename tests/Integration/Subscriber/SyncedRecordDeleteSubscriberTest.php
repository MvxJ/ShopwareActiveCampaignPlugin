<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Subscriber;

use Mvx\ActiveCampaign\Subscriber\Delete\DeletedSyncRecord;
use Mvx\ActiveCampaign\Subscriber\Delete\SyncedRecordDeleteSubscriber;
use Mvx\ActiveCampaign\Subscriber\Delete\SyncedRecordsDeletedEvent;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Test\TestCaseBase\EventDispatcherBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * The remote ids of deleted records are read before the foreign keys remove their sync state and
 * passed on only after a successful delete of the live record.
 */
#[CoversClass(SyncedRecordDeleteSubscriber::class)]
#[CoversClass(SyncedRecordsDeletedEvent::class)]
#[CoversClass(DeletedSyncRecord::class)]
final class SyncedRecordDeleteSubscriberTest extends TestCase
{
    use ConnectionTestBehaviour;
    use EventDispatcherBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    /** @var list<SyncedRecordsDeletedEvent> */
    private array $deleted = [];

    private string $connectionId;

    protected function setUp(): void
    {
        $this->connectionId = $this->newConnection([TestDefaults::SALES_CHANNEL]);
        $this->deleted = [];
        $this->addEventListener($this->eventDispatcher(), SyncedRecordsDeletedEvent::class, function (SyncedRecordsDeletedEvent $event): void {
            $this->deleted[] = $event;
        });
    }

    public function testDeletedCustomerCarriesItsRemoteIds(): void
    {
        $customerId = $this->newCustomerId();
        $this->synced(SyncEntity::Customer, $customerId, RemoteType::Contact, '101');
        $this->synced(SyncEntity::Customer, $customerId, RemoteType::EcomCustomer, '202');
        $this->store()->markPending($this->key(SyncEntity::Customer, $customerId, $this->newConnection()), 'never-sent', new \DateTimeImmutable());

        $this->repo('customer')->delete([['id' => $customerId]], Context::createDefaultContext());

        static::assertCount(1, $this->deleted);
        $records = $this->deleted[0]->records;
        usort($records, static fn (DeletedSyncRecord $a, DeletedSyncRecord $b): int => strcmp($a->remoteId, $b->remoteId));
        static::assertSame(['101', '202'], array_map(static fn (DeletedSyncRecord $record): string => $record->remoteId, $records), 'rows without remote id are left out');
        static::assertSame(RemoteType::Contact, $records[0]->remoteType);
        static::assertSame(SyncEntity::Customer, $records[0]->entity);
        static::assertSame($customerId, $records[0]->entityId);
        static::assertSame($this->connectionId, $records[0]->connectionId);
        static::assertSame(TestDefaults::SALES_CHANNEL, $records[0]->salesChannelId);
        static::assertSame(['ref' => 'contact-101'], $records[0]->remoteRefs);
        static::assertSame(0, $this->stateRows(SyncEntity::Customer, $customerId), 'the rows are gone after the delete');
    }

    public function testDeletedNewsletterRecipientAndOrder(): void
    {
        $recipientId = $this->newNewsletterRecipientId();
        $orderId = $this->newOrderId();
        $this->synced(SyncEntity::NewsletterRecipient, $recipientId, RemoteType::Contact, '303');
        $this->synced(SyncEntity::Order, $orderId, RemoteType::EcomOrder, '404');

        $this->repo('newsletter_recipient')->delete([['id' => $recipientId]], Context::createDefaultContext());
        $this->repo('order')->delete([['id' => $orderId]], Context::createDefaultContext());

        static::assertCount(2, $this->deleted);
        static::assertSame([SyncEntity::NewsletterRecipient, '303'], [$this->deleted[0]->records[0]->entity, $this->deleted[0]->records[0]->remoteId]);
        static::assertSame([SyncEntity::Order, '404', $orderId], [$this->deleted[1]->records[0]->entity, $this->deleted[1]->records[0]->remoteId, $this->deleted[1]->records[0]->entityId]);
        static::assertSame(0, $this->stateRows(SyncEntity::Order, $orderId));
    }

    public function testFailedDeleteDispatchesNothing(): void
    {
        $customerId = $this->newCustomerId();
        $this->synced(SyncEntity::Customer, $customerId, RemoteType::Contact, '101');
        $this->addEventListener($this->eventDispatcher(), PreWriteValidationEvent::class, static function (): void {
            throw new \RuntimeException('delete refused');
        });

        try {
            $this->repo('customer')->delete([['id' => $customerId]], Context::createDefaultContext());
            static::fail('the delete must fail');
        } catch (\RuntimeException $e) {
            static::assertSame('delete refused', $e->getMessage());
        }

        static::assertSame([], $this->deleted);
        static::assertSame(1, $this->stateRows(SyncEntity::Customer, $customerId));
    }

    public function testDeleteOfADraftOrderVersionIsIgnored(): void
    {
        $orderId = $this->newOrderId();
        $this->synced(SyncEntity::Order, $orderId, RemoteType::EcomOrder, '404');
        $context = Context::createDefaultContext();
        $versionId = $this->repo('order')->createVersion($orderId, $context);

        $this->repo('order')->delete([['id' => $orderId]], $context->createWithVersionId($versionId));

        static::assertSame([], $this->deleted);
        static::assertSame(1, $this->stateRows(SyncEntity::Order, $orderId), 'the live order keeps its state');
    }

    public function testUnsyncedRecordsDispatchNothing(): void
    {
        $customerId = $this->newCustomerId();

        $this->repo('customer')->delete([['id' => $customerId]], Context::createDefaultContext());

        static::assertSame([], $this->deleted);
    }

    private function synced(SyncEntity $entity, string $entityId, RemoteType $remoteType, string $remoteId): void
    {
        $key = $this->key($entity, $entityId, $this->connectionId, $remoteType);
        $now = new \DateTimeImmutable();
        $this->store()->markPending($key, 'hash-' . $remoteId, $now);
        $this->store()->markSynced($key, $remoteId, ['ref' => $remoteType->value . '-' . $remoteId], 'hash-' . $remoteId, $now);
    }

    private function eventDispatcher(): EventDispatcherInterface
    {
        $dispatcher = static::getContainer()->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }
}
