<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexer;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexingMessage;

/**
 * Custom object records: wishlist items and product reviews of registered customers. Product renames
 * and price changes do not fan out to wishlist items; a full re-index refreshes them.
 *
 * Watched: customer_wishlist_product, product_review.
 */
final class ActiveCampaignCustomObjectIndexer extends EntityIndexer
{
    use SyncIndexerBehaviour;

    public const NAME = 'activecampaign.custom-object';

    private const WISHLIST = 'customer_wishlist_product';
    private const REVIEW = 'product_review';

    public function getName(): string
    {
        return self::NAME;
    }

    protected function targets(): array
    {
        return [[SyncEntity::WishlistProduct, RemoteType::CustomObjectRecord], [SyncEntity::ProductReview, RemoteType::CustomObjectRecord]];
    }

    protected function collect(EntityWrittenContainerEvent $event): array
    {
        return array_filter([
            self::WISHLIST => WrittenIds::fromEvent($event, self::WISHLIST),
            self::REVIEW => WrittenIds::fromEvent($event, self::REVIEW),
        ]);
    }

    protected function processKind(string $kind, array $ids, Lane $lane, EntityIndexingMessage $message): IndexingOutcome
    {
        return match ($kind) {
            self::WISHLIST => $this->processor->process(SyncEntity::WishlistProduct, $ids, $lane),
            self::REVIEW => $this->processor->process(SyncEntity::ProductReview, $ids, $lane),
            default => new IndexingOutcome(),
        };
    }

    protected function phases(): array
    {
        return [
            self::WISHLIST => [
                'sql' => 'SELECT wp.`id` FROM `customer_wishlist_product` wp
                    INNER JOIN `customer_wishlist` w ON w.`id` = wp.`customer_wishlist_id` WHERE w.`sales_channel_id` IN (:channels)',
                'idColumn' => 'wp.`id`',
                'targets' => [[SyncEntity::WishlistProduct, RemoteType::CustomObjectRecord]],
            ],
            self::REVIEW => [
                'sql' => 'SELECT r.`id` FROM `product_review` r WHERE r.`customer_id` IS NOT NULL AND r.`sales_channel_id` IN (:channels)',
                'idColumn' => 'r.`id`',
                'targets' => [[SyncEntity::ProductReview, RemoteType::CustomObjectRecord]],
            ],
        ];
    }
}
