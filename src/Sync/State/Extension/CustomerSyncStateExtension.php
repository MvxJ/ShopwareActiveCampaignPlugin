<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State\Extension;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Checkout\Customer\CustomerDefinition;

final class CustomerSyncStateExtension extends SyncStateExtension
{
    /**
     * Shopware 6.6 (removed from EntityExtension in 6.7).
     */
    public function getDefinitionClass(): string
    {
        return CustomerDefinition::class;
    }

    protected function syncEntity(): SyncEntity
    {
        return SyncEntity::Customer;
    }
}
