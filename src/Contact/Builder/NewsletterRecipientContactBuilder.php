<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Builder;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;

final class NewsletterRecipientContactBuilder extends AbstractContactBuilder
{
    public function entity(): SyncEntity
    {
        return SyncEntity::NewsletterRecipient;
    }
}
