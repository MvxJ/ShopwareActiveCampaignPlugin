<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

use Mvx\ActiveCampaign\Indexer\RootIdResolver;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertModule;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettingsProvider;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Product\Events\ProductIndexerEvent;
use Shopware\Core\Content\Product\Events\ProductStockAlteredEvent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Stock and price changes of products somebody waits for: order stock (ProductStockAlteredEvent,
 * plain SQL in the core), administration and API writes (ProductIndexerEvent, after `available` is
 * recomputed; a parent's change reaches its variants), written prices and new wishlist entries (the
 * baseline of their price). Only products of interest are queued (one query per batch), and the
 * check runs in the worker, independent of the catalog sync.
 */
final readonly class ProductAlertChangeSubscriber implements EventSubscriberInterface
{
    public const CHUNK_SIZE = 200;

    public function __construct(
        private ProductAlertModule $module,
        private AlertSettingsProvider $settings,
        private AlertInterest $interest,
        private RootIdResolver $roots,
        private SyncDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ProductStockAlteredEvent::class => 'onStockAltered',
            ProductIndexerEvent::class => 'onIndexed',
            'product_price.written' => 'onWritten',
            'customer_wishlist_product.written' => 'onWritten',
        ];
    }

    public function onStockAltered(ProductStockAlteredEvent $event): void
    {
        $this->queue(array_values(array_filter($event->getIds(), 'is_string')), false);
    }

    public function onIndexed(ProductIndexerEvent $event): void
    {
        if ($event->getContext()->getVersionId() !== Defaults::LIVE_VERSION) {
            return;
        }
        $this->queue(array_values(array_filter($event->getIds(), 'is_string')), true);
    }

    public function onWritten(EntityWrittenEvent $event): void
    {
        if ($event->getContext()->getVersionId() !== Defaults::LIVE_VERSION) {
            return;
        }
        $ids = [];
        foreach ($event->getPayloads() as $payload) {
            if (\is_array($payload) && \is_string($payload['productId'] ?? null)) {
                $ids[] = $payload['productId'];
            }
        }
        $this->queue($ids, false);
    }

    /**
     * @param list<string> $productIds
     */
    private function queue(array $productIds, bool $withVariants): void
    {
        if ($productIds === [] || !$this->module->isGloballyEnabled()) {
            return;
        }

        try {
            if ($withVariants) {
                $productIds = [...$productIds, ...$this->roots->variantsOf($productIds)];
            }
            $pairs = $this->interest->pairs($productIds, $this->settings->wishlistConnections() !== []);
            $ids = array_values(array_unique(array_map(static fn (array $pair): string => $pair['productId'], $pairs)));
            foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
                $this->dispatcher->dispatch(new ProductAlertCheckMessage($chunk));
            }
        } catch (\Throwable $error) {
            $this->logger->error('Changed products could not be queued for product alerts: {message}', ['message' => $error->getMessage(), 'exception' => $error]);
        }
    }
}
