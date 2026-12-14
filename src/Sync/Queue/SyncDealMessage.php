<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * ActiveCampaign CRM deal of an order.
 */
final readonly class SyncDealMessage extends AbstractSyncRecordsMessage
{
    public static function remoteType(): RemoteType
    {
        return RemoteType::Deal;
    }

    public static function entities(): array
    {
        return [SyncEntity::Order];
    }
}
