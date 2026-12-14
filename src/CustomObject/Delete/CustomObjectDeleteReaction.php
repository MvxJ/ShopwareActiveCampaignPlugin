<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Delete;

use Mvx\ActiveCampaign\Subscriber\Delete\SyncedRecordsDeletedEvent;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Deleted wishlist items and reviews (also through a deleted wishlist, product or customer) are
 * deleted in ActiveCampaign by external id, up to 50 per message. ActiveCampaign mirrors the shop's
 * data here, so this is independent of the contact delete mode.
 */
final readonly class CustomObjectDeleteReaction implements EventSubscriberInterface
{
    public function __construct(
        private SyncDispatcher $dispatcher,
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
        $externalIds = [];
        foreach ($event->records as $record) {
            $schemaId = $record->remoteRefs['schemaId'] ?? null;
            if ($record->remoteType === RemoteType::CustomObjectRecord && \is_string($schemaId) && $schemaId !== '') {
                $externalIds[$record->connectionId][$schemaId][] = $record->entityId;
            }
        }
        try {
            foreach (DeleteCustomObjectRecordsMessage::chunked($externalIds) as $message) {
                $this->dispatcher->dispatch($message);
            }
        } catch (\Throwable $error) {
            $this->logger->error('Reaction to deleted custom object records failed: {message}', ['message' => $error->getMessage(), 'exception' => $error]);
        }
    }
}
