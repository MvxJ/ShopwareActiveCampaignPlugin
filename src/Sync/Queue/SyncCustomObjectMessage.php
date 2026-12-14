<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * ActiveCampaign custom object records of wishlist items and product reviews.
 */
final readonly class SyncCustomObjectMessage extends AbstractSyncRecordsMessage
{
    public static function remoteType(): RemoteType
    {
        return RemoteType::CustomObjectRecord;
    }

    public static function entities(): array
    {
        return [SyncEntity::WishlistProduct, SyncEntity::ProductReview];
    }
}
