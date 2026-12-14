<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Delete;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Privacy\Erasure\DeletedContactEraser;
use Mvx\ActiveCampaign\Privacy\Erasure\RemoteErasurePlanner;
use Mvx\ActiveCampaign\Subscriber\Delete\DeletedSyncRecord;
use Mvx\ActiveCampaign\Subscriber\Delete\SyncedRecordsDeletedEvent;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Reaction to deleted customers and newsletter recipients: the contact is deleted (connection option
 * contactDeleteMode = delete, the default) or anonymised (anonymize) in ActiveCampaign, and the address
 * goes on the erasure list, unless another Shopware record still belongs to it:
 *
 *  - another record synced to the same contact (e.g. a second guest account): that record is synced
 *    again, the contact stays;
 *  - the newsletter recipient of a deleted customer (same e-mail address and sales channel, with a
 *    consent decision): it is synced as its own contact, which keeps the subscription status.
 *
 * Only queue messages are dispatched (contract of SyncedRecordsDeletedEvent); errors are logged and
 * never break the delete.
 */
final readonly class ContactDeleteReaction implements EventSubscriberInterface
{
    public function __construct(
        private SyncStateStore $store,
        private ContactSettingsProvider $settings,
        private RecordChangeProcessor $processor,
        private SyncDispatcher $dispatcher,
        private Connection $connection,
        private DeletedContactEraser $eraser,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [SyncedRecordsDeletedEvent::class => 'onDeleted'];
    }

    public function onDeleted(SyncedRecordsDeletedEvent $event): void
    {
        $deleted = [];
        foreach ($event->records as $record) {
            $deleted[$record->entity->value][$record->entityId] = true;
        }

        foreach ($event->records as $record) {
            if ($record->remoteType !== RemoteType::Contact) {
                continue;
            }
            try {
                $this->react($record, $deleted);
            } catch (\Throwable $error) {
                $this->logger->error('Reaction to a deleted contact failed: {message}', [
                    'message' => $error->getMessage(),
                    'connectionId' => $record->connectionId,
                    'entity' => $record->entity->value,
                    'exception' => $error,
                ]);
            }
        }
    }

    /**
     * @param array<string, array<string, true>> $deleted ids of the deleted records per entity
     */
    private function react(DeletedSyncRecord $record, array $deleted): void
    {
        $remaining = [];
        foreach ($this->store->findByRemoteId($record->connectionId, RemoteType::Contact, $record->remoteId) as $other) {
            if (!isset($deleted[$other->entity->value][$other->entityId])) {
                $remaining[$other->entity->value][] = $other->entityId;
            }
        }
        if ($record->entity === SyncEntity::Customer) {
            foreach ($this->recipientsOf($record) as $recipientId) {
                if (!isset($deleted[SyncEntity::NewsletterRecipient->value][$recipientId])) {
                    $remaining[SyncEntity::NewsletterRecipient->value][] = $recipientId;
                }
            }
        }

        if ($remaining !== []) {
            foreach ($remaining as $entity => $ids) {
                $this->processor->process(SyncEntity::from($entity), array_values(array_unique($ids)), Lane::Live, [RemoteType::Contact]);
            }

            return;
        }

        $mode = $this->settings->forConnection($record->connectionId)->deleteMode;
        if ($mode === ContactDeleteMode::Keep) {
            return;
        }
        $email = \is_string($record->remoteRefs['email'] ?? null) ? $record->remoteRefs['email'] : null;
        foreach (RemoteErasurePlanner::plan($record->connectionId, [self::state($record)], [], $mode, $record->entityId) as $message) {
            $this->dispatcher->dispatch($message);
        }
        $this->eraser->erase($record->connectionId, $record->entity, $record->entityId, $email, $mode);
    }

    private static function state(DeletedSyncRecord $record): SyncStateRecord
    {
        return new SyncStateRecord('', $record->entity, $record->entityId, $record->connectionId, $record->remoteType, $record->remoteId, $record->remoteRefs, null, null, SyncStatus::Synced, 0, null, null, null, null);
    }

    /**
     * @return list<string>
     */
    private function recipientsOf(DeletedSyncRecord $record): array
    {
        $email = $record->remoteRefs['email'] ?? null;
        if (!\is_string($email) || $email === '' || $record->salesChannelId === null) {
            return [];
        }

        $ids = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `newsletter_recipient` WHERE `email` = :email AND `sales_channel_id` = :channel
                AND `status` IN (\'direct\', \'optIn\', \'optOut\')',
            ['email' => $email, 'channel' => Uuid::fromHexToBytes($record->salesChannelId)],
        );

        return array_values(array_filter($ids, 'is_string'));
    }
}
