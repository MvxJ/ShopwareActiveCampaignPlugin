<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * DeepData e-commerce customer of a customer.
 */
final readonly class SyncEcomCustomerMessage extends AbstractSyncRecordsMessage
{
    public static function remoteType(): RemoteType
    {
        return RemoteType::EcomCustomer;
    }

    public static function entities(): array
    {
        return [SyncEntity::Customer];
    }
}
