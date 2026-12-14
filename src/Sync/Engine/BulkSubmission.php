<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

final readonly class BulkSubmission
{
    /**
     * @param list<string> $entityIds records contained in the batch
     */
    public function __construct(
        public string $batchId,
        public array $entityIds,
    ) {
    }
}
