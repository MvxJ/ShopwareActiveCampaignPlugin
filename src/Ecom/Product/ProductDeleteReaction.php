<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Mvx\ActiveCampaign\Subscriber\Delete\SyncedRecordsDeletedEvent;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Deleted catalog products (with their variants, see SyncedRecordDeleteSubscriber) are hidden in
 * every connection that has them: one DeleteProductsMessage per connection and 50 products.
 */
final readonly class ProductDeleteReaction implements EventSubscriberInterface
{
    public function __construct(
        private CatalogSettingsProvider $settings,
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
        $byConnection = [];
        foreach ($event->records as $record) {
            if ($record->remoteType === RemoteType::Product) {
                $byConnection[$record->connectionId][$record->entityId] = true;
            }
        }

        foreach ($byConnection as $connectionId => $ids) {
            $connectionId = (string) $connectionId;
            try {
                $legacyId = $this->settings->forConnection($connectionId)->deepDataConnectionId;
                if ($legacyId === null) {
                    continue;
                }
                foreach (array_chunk(array_map('strval', array_keys($ids)), DeleteProductsMessage::MAX_IDS) as $chunk) {
                    $this->dispatcher->dispatch(new DeleteProductsMessage($connectionId, $chunk, $legacyId));
                }
            } catch (\Throwable $error) {
                $this->logger->error('Reaction to deleted catalog products failed: {message}', [
                    'message' => $error->getMessage(),
                    'connectionId' => $connectionId,
                    'exception' => $error,
                ]);
            }
        }
    }
}
