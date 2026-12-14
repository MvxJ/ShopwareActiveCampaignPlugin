<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * DeepData e-commerce order of an order.
 */
final readonly class SyncOrderMessage extends AbstractSyncRecordsMessage
{
    public static function remoteType(): RemoteType
    {
        return RemoteType::EcomOrder;
    }

    public static function entities(): array
    {
        return [SyncEntity::Order];
    }
}
