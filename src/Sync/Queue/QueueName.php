<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

/**
 * Messenger transports of the plugin (see Resources/config/packages/mvx_active_campaign_messenger.php).
 */
final class QueueName
{
    /** Live changes (customer saved, order shipped, ...). */
    public const LIVE = 'activecampaign';
    /** Reindex, historical and bulk imports; consumed after the live queue. */
    public const BULK = 'activecampaign_bulk';
    public const ALL = [self::LIVE, self::BULK];

    private function __construct()
    {
    }
}
