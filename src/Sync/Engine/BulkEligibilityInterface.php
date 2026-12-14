<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;

/**
 * Optional for bulk writers: records the bulk API cannot write completely (e.g. contacts whose
 * tags must be removed: bulk_import only adds tags) are sent record by record on the bulk lane.
 */
interface BulkEligibilityInterface
{
    /**
     * @param array<string, mixed> $payload
     */
    public function acceptsBulk(array $payload, ?SyncStateRecord $state): bool;
}
