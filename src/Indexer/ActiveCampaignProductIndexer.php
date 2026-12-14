<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexer;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexingMessage;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Products of the product catalog (live version), in every sales channel they are visible in.
 *
 * Watched: product, product_translation, product_price, product_media, product_category,
 * product_visibility and SEO URLs of the product detail page. A change of a parent product also
 * re-hashes its variants (inherited values). Renaming a category or a media file does not: run
 * `bin/console dal:refresh:index --only=activecampaign.product` afterwards. Stock changes of orders
 * and removed visibilities come from ProductChangeSubscriber (ProductChangesMessage). A full reindex also visits products that
 * were synced before but are no longer visible, so they are hidden.
 */
final class ActiveCampaignProductIndexer extends EntityIndexer
{
    use SyncIndexerBehaviour;

    public const NAME = 'activecampaign.product';

    private const PRODUCT = 'product';

    /** @var array<string, string> child entity => table (column product_id) */
    private const CHILDREN = [
        'product_price' => 'product_price',
        'product_media' => 'product_media',
        'product_visibility' => 'product_visibility',
    ];

    public function getName(): string
    {
        return self::NAME;
    }

    protected function targets(): array
    {
        return [[SyncEntity::Product, RemoteType::Product]];
    }

    protected function collect(EntityWrittenContainerEvent $event): array
    {
        $products = [
            WrittenIds::fromEvent($event, 'product'),
            WrittenIds::fromEvent($event, 'product_translation', 'productId'),
            WrittenIds::fromEvent($event, 'product_category', 'productId', [], true),
            $this->resolver->productsOfSeoUrls(WrittenIds::fromEvent($event, 'seo_url')),
        ];
        foreach (self::CHILDREN as $entity => $table) {
            $ids = WrittenIds::fromEvent($event, $entity);
            if ($ids !== []) {
                $products[] = $this->resolver->lookup($table, 'product_id', $ids, 'product_version_id');
            }
        }

        $products = self::merge(...$products);

        return array_filter([self::PRODUCT => self::merge($products, $this->resolver->variantsOf($products))]);
    }

    protected function processKind(string $kind, array $ids, Lane $lane, EntityIndexingMessage $message): IndexingOutcome
    {
        return $kind === self::PRODUCT
            ? $this->processor->process(SyncEntity::Product, $ids, $lane, [RemoteType::Product])
            : new IndexingOutcome();
    }

    protected function phases(): array
    {
        return [
            self::PRODUCT => [
                // equality per column, so that MySQL uses the product key of both tables
                'sql' => 'SELECT p.`id` FROM `product` p
                    WHERE p.`version_id` = :live
                      AND (EXISTS (
                          SELECT 1 FROM `product_visibility` pv
                          WHERE pv.`product_id` = p.`id` AND pv.`product_version_id` = :live AND pv.`sales_channel_id` IN (:channels)
                      ) OR EXISTS (
                          SELECT 1 FROM `product_visibility` pv
                          WHERE pv.`product_id` = p.`parent_id` AND pv.`product_version_id` = :live AND pv.`sales_channel_id` IN (:channels)
                      ) OR EXISTS (
                          SELECT 1 FROM `activecampaign_sync_state` s
                          WHERE s.`product_id` = p.`id` AND s.`product_version_id` = p.`version_id` AND s.`remote_type` = \'product\'
                      ))',
                'idColumn' => 'p.`id`',
                'targets' => $this->targets(),
                'parameters' => ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ],
        ];
    }
}
