<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Resync;

use Mvx\ActiveCampaign\Sync\Queue\BulkLaneMessageInterface;

/**
 * One step of a resync run: continues after $lastId of the entity at $entityIndex (keyset).
 */
final readonly class ConnectionResyncMessage implements BulkLaneMessageInterface
{
    public function __construct(
        public string $runId,
        public int $entityIndex = 0,
        public string $lastId = '',
    ) {
    }
}
