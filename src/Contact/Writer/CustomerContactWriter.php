<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Writer;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;

final class CustomerContactWriter extends AbstractContactWriter
{
    public function entity(): SyncEntity
    {
        return SyncEntity::Customer;
    }
}
