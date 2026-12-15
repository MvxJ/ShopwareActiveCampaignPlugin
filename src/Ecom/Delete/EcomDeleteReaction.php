<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Delete;

use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizeRemoteDataMessage;
use Mvx\ActiveCampaign\Subscriber\Delete\DeletedSyncRecord;
use Mvx\ActiveCampaign\Subscriber\Delete\SyncedRecordsDeletedEvent;
use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Deleted orders and customers are deleted in ActiveCampaign (with delete mode "anonymize" the
 * e-commerce customer is anonymised instead). An e-commerce customer that another Shopware customer
 * still shares (guest records with one address) is kept. The orders of a deleted customer are handled
 * by Privacy\Erasure\CustomerOrderCollector. The carts of a deleted
 * customer go with it (foreign key); its remote carts go with the remote customer.
 *
 * Orders and e-commerce customers adopted from another integration (migration, remote reference
 * `legacy`) are never deleted in ActiveCampaign.
 *
 * @todo sandbox: whether deleting an e-commerce customer also deletes its orders and carts
 */
final readonly class EcomDeleteReaction implements EventSubscriberInterface
{
    public function __construct(
        private SyncStateStore $store,
        private SyncDispatcher $dispatcher,
        private ContactSettingsProvider $settings,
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
            try {
                $message = $this->message($record, $deleted);
                if ($message !== null) {
                    $this->dispatcher->dispatch($message);
                }
            } catch (\Throwable $error) {
                $this->logger->error('Reaction to a deleted e-commerce record failed: {message}', [
                    'message' => $error->getMessage(),
                    'connectionId' => $record->connectionId,
                    'entity' => $record->entity->value,
                    'exception' => $error,
                ]);
            }
        }
    }

    /**
     * @param array<string, array<string, true>> $deleted
     */
    private function message(DeletedSyncRecord $record, array $deleted): ?AbstractOperationMessage
    {
        if (($record->remoteRefs['legacy'] ?? false) === true) {
            return null;
        }
        if ($record->remoteType === RemoteType::EcomOrder) {
            return ($record->remoteRefs['deleted'] ?? false) === true ? null : new DeleteEcomRecordMessage($record->connectionId, DeleteEcomRecordMessage::ORDER, $record->remoteId);
        }
        if ($record->remoteType !== RemoteType::EcomCustomer) {
            return null;
        }
        foreach ($this->store->findByRemoteId($record->connectionId, RemoteType::EcomCustomer, $record->remoteId) as $other) {
            if (!isset($deleted[$other->entity->value][$other->entityId])) {
                return null;
            }
        }

        if ($this->settings->forConnection($record->connectionId)->deleteMode === ContactDeleteMode::Anonymize) {
            return new AnonymizeRemoteDataMessage($record->connectionId, $record->entityId, null, [], null, $record->remoteId);
        }

        return new DeleteEcomRecordMessage($record->connectionId, DeleteEcomRecordMessage::CUSTOMER, $record->remoteId);
    }
}
