<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\Payload\PayloadDraft;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Context;

/**
 * Catalog product (Ecommerce GraphQL ProductInput) of a Shopware product for the connection's
 * DeepData connection (`legacyConnectionId`). One ActiveCampaign product per buyable product:
 * variants and simple products; parents with variants are skipped (`variant_parent`), their
 * changes reach the variants through the indexer.
 *
 * Each product is built in one sales channel of the connection (CatalogSettings::channelFor()),
 * which also decides about the module gate. A product that is inactive, not visible in any channel
 * of the connection, outside the category filter, not available while only available products are
 * sent, or not shown by the channel gets the hidden payload (ProductMutation::hidden()).
 *
 * Queries per batch: settings 2 (memoized), pre-queries 2, then per sales channel the context, the
 * sales channel product search with its associations, domains 1 and SEO URLs 1.
 */
final readonly class ProductPayloadBuilder implements PayloadBuilderInterface
{
    public function __construct(
        private CatalogSettingsProvider $settings,
        private ProductRecordLoader $loader,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Product;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Product;
    }

    public function module(): Module
    {
        return Module::ProductCatalog;
    }

    public function build(array $entityIds, ConnectionEntity $connection, Context $context): array
    {
        if ($entityIds === []) {
            return [];
        }
        $settings = $this->settings->forConnection($connection->getId());
        $legacyId = $settings->deepDataConnectionId;
        $records = $this->loader->records($entityIds);

        $results = [];
        /** @var array<string, list<ProductRecord>> $byChannel */
        $byChannel = [];
        foreach ($records as $id => $record) {
            if ($legacyId === null) {
                $results[$id] = new SkipReason(SkipReason::NO_DEEP_DATA_CONNECTION);

                continue;
            }
            if ($record->childCount > 0) {
                $results[$id] = new SkipReason(SkipReason::VARIANT_PARENT);

                continue;
            }
            $channel = $settings->channelFor($record->visibleIn);
            if ($channel === null || !$record->active || !$settings->matchesCategories($record->categoryTree)
                || ($settings->onlyAvailable && !$record->available)) {
                $results[$id] = new PayloadDraft($channel ?? $settings->defaultChannel(), ProductMutation::hidden($id, $legacyId));

                continue;
            }
            $byChannel[$channel][] = $record;
        }

        foreach ($byChannel as $channelId => $channelRecords) {
            $channelId = (string) $channelId;
            $ids = [];
            foreach ($channelRecords as $record) {
                $ids[] = $record->id;
                if ($record->parentId !== null) {
                    $ids[] = $record->parentId;
                }
            }
            $loaded = $this->loader->inChannel($channelId, $ids);
            foreach ($channelRecords as $record) {
                $product = $loaded['products'][$record->id] ?? null;
                \assert($legacyId !== null);
                $results[$record->id] = new PayloadDraft($channelId, $product === null
                    ? ProductMutation::hidden($record->id, $legacyId)
                    : ProductPayloadMapper::map(
                        $product,
                        $record->parentId === null ? null : ($loaded['products'][$record->parentId] ?? null),
                        $loaded['channel'],
                        $legacyId,
                        $loaded['paths'],
                    ));
            }
        }

        return $results;
    }
}
