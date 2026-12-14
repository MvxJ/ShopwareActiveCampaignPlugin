<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * ActiveCampaign CRM account of a B2B customer.
 */
final readonly class SyncAccountMessage extends AbstractSyncRecordsMessage
{
    public static function remoteType(): RemoteType
    {
        return RemoteType::Account;
    }

    public static function entities(): array
    {
        return [SyncEntity::Customer];
    }
}
