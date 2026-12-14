<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * Bulk import of up to MAX_IDS records (reindex, historical import) through a bulk writer. Always on
 * the bulk transport.
 */
final readonly class BulkSyncMessage implements ActiveCampaignMessageInterface
{
    public const MAX_IDS = 500;

    /** @var list<string> */
    public array $entityIds;

    /**
     * @param list<string> $entityIds
     */
    public function __construct(
        public string $connectionId,
        public SyncEntity $entity,
        public RemoteType $remoteType,
        array $entityIds,
        public int $rateLimitDeferrals = 0,
    ) {
        $entityIds = array_values(array_unique($entityIds));
        if ($entityIds === [] || \count($entityIds) > self::MAX_IDS) {
            throw new \InvalidArgumentException(\sprintf('A bulk sync message carries 1 to %d ids, %d given.', self::MAX_IDS, \count($entityIds)));
        }
        $this->entityIds = $entityIds;
    }
}
