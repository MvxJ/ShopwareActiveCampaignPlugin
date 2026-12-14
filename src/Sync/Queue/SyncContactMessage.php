<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * Contact of a customer or newsletter recipient.
 */
final readonly class SyncContactMessage extends AbstractSyncRecordsMessage
{
    public static function remoteType(): RemoteType
    {
        return RemoteType::Contact;
    }

    public static function entities(): array
    {
        return [SyncEntity::Customer, SyncEntity::NewsletterRecipient];
    }
}
