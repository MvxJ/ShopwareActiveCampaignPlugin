<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State\Extension;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Content\Newsletter\Aggregate\NewsletterRecipient\NewsletterRecipientDefinition;

final class NewsletterRecipientSyncStateExtension extends SyncStateExtension
{
    /**
     * Shopware 6.6 (removed from EntityExtension in 6.7).
     */
    public function getDefinitionClass(): string
    {
        return NewsletterRecipientDefinition::class;
    }

    protected function syncEntity(): SyncEntity
    {
        return SyncEntity::NewsletterRecipient;
    }
}
