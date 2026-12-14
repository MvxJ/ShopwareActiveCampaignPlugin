<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * Checks a submitted bulk import until ActiveCampaign finished it. Carries the payload hash of every
 * submitted record, so the rows can be marked synced with the hash that was sent.
 */
final readonly class BulkImportStatusMessage implements ActiveCampaignMessageInterface
{
    public const CHECK_DELAY_SECONDS = 60;
    public const MAX_AGE_SECONDS = 86400;

    /**
     * @param array<string, string> $hashes payload hash keyed by entity id
     */
    public function __construct(
        public string $connectionId,
        public SyncEntity $entity,
        public RemoteType $remoteType,
        public string $batchId,
        public array $hashes,
        public int $submittedAt,
    ) {
    }
}
