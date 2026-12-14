<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Writer;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;

final readonly class ProductReviewRecordWriter extends AbstractCustomObjectRecordWriter
{
    public function entity(): SyncEntity
    {
        return SyncEntity::ProductReview;
    }
}
