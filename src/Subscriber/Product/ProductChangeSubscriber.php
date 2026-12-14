<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\Product;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Indexer\ChannelConnectionMap;
use Mvx\ActiveCampaign\Indexer\ProductChangesMessage;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Indexer\RootIdResolver;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Product\Aggregate\ProductVisibility\ProductVisibilityDefinition;
use Shopware\Core\Content\Product\Events\ProductStockAlteredEvent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityDeleteEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Product changes the catalog indexer cannot see in the write event; the products are queued with a
 * ProductChangesMessage (RecordChangeProcessor in the worker), so neither the checkout nor the
 * administration builds catalog payloads.
 *
 *  - Stock: orders change stock with plain SQL in Shopware's StockStorage (no DAL write), which
 *    updates `stock` and `available` and then dispatches ProductStockAlteredEvent.
 *  - Removed visibilities: the delete event of a product_visibility row has no product id, so the
 *    products (and variants that inherit the visibility) are read before the delete.
 */
final readonly class ProductChangeSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private RecordChangeProcessor $processor,
        private ChannelConnectionMap $channels,
        private RootIdResolver $resolver,
        private Connection $connection,
        private SyncDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ProductStockAlteredEvent::class => 'onStockAltered',
            EntityDeleteEvent::class => 'beforeDelete',
        ];
    }

    public function onStockAltered(ProductStockAlteredEvent $event): void
    {
        $this->queue(array_values(array_filter($event->getIds(), 'is_string')));
    }

    public function beforeDelete(EntityDeleteEvent $event): void
    {
        $visibilityIds = [];
        foreach ($event->getCommands() as $command) {
            $id = $command->getPrimaryKey()['id'] ?? null;
            if ($command instanceof DeleteCommand && $command->getEntityName() === ProductVisibilityDefinition::ENTITY_NAME && \is_string($id)) {
                $visibilityIds[] = $id;
            }
        }
        if ($visibilityIds === [] || !$this->isActive() || $event->getContext()->getVersionId() !== Defaults::LIVE_VERSION) {
            return;
        }

        try {
            $productIds = array_values(array_filter($this->connection->fetchFirstColumn(
                'SELECT DISTINCT LOWER(HEX(`product_id`)) FROM `product_visibility` WHERE `id` IN (:ids) AND `product_version_id` = :live',
                ['ids' => $visibilityIds, 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
                ['ids' => ArrayParameterType::BINARY],
            ), 'is_string'));
            if ($productIds === []) {
                return;
            }
            $productIds = array_values(array_unique([...$productIds, ...$this->resolver->variantsOf($productIds)]));
        } catch (\Throwable $error) {
            $this->logger->error('Products of deleted visibilities could not be read: {message}', ['message' => $error->getMessage(), 'exception' => $error]);

            return;
        }

        $event->addSuccess(fn () => $this->queue($productIds));
    }

    /**
     * @param list<string> $productIds
     */
    private function queue(array $productIds): void
    {
        if ($productIds === []) {
            return;
        }

        try {
            if ($this->isActive()) {
                foreach (array_chunk(array_values(array_unique(array_map('strtolower', $productIds))), 500) as $chunk) {
                    $this->dispatcher->dispatch(new ProductChangesMessage($chunk));
                }
            }
        } catch (\Throwable $error) {
            $this->logger->error('Changed catalog products could not be queued: {message}', ['message' => $error->getMessage(), 'exception' => $error]);
        }
    }

    private function isActive(): bool
    {
        return $this->processor->isSynced(SyncEntity::Product, RemoteType::Product) && $this->channels->hasAssignedChannels();
    }
}
