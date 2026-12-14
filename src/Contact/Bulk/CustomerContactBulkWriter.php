<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Bulk;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;

final class CustomerContactBulkWriter extends AbstractContactBulkWriter
{
    public function entity(): SyncEntity
    {
        return SyncEntity::Customer;
    }
}
