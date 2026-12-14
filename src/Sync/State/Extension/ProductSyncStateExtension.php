<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State\Extension;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Content\Product\ProductDefinition;

final class ProductSyncStateExtension extends SyncStateExtension
{
    /**
     * Shopware 6.6 (removed from EntityExtension in 6.7).
     */
    public function getDefinitionClass(): string
    {
        return ProductDefinition::class;
    }

    protected function syncEntity(): SyncEntity
    {
        return SyncEntity::Product;
    }
}
