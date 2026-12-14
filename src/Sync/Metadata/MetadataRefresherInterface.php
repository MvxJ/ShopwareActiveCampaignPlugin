<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Metadata;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Refreshes a cache of ActiveCampaign metadata of a connection (lists, tags, fields, forms,
 * automations). Auto-tagged; run hourly by the metadata refresh task.
 */
#[AutoconfigureTag(self::TAG)]
interface MetadataRefresherInterface
{
    public const TAG = 'mvx_active_campaign.sync.metadata_refresher';

    public function refresh(ActiveCampaignClient $client, ConnectionEntity $connection): void;
}
