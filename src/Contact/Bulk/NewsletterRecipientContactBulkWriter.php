<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Bulk;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;

final class NewsletterRecipientContactBulkWriter extends AbstractContactBulkWriter
{
    public function entity(): SyncEntity
    {
        return SyncEntity::NewsletterRecipient;
    }
}
