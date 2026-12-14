<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;

/**
 * One record of a BatchWriterInterface call: its key, current payload and sync state.
 */
final readonly class BatchRecord
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public SyncStateKey $key,
        public array $payload,
        public ?SyncStateRecord $state,
    ) {
    }
}
