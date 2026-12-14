<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\Delete;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * A synced record (it has a remote id) as it was read right before its delete. Ids are hex.
 */
final readonly class DeletedSyncRecord
{
    /**
     * @param array<string, mixed> $remoteRefs
     * @param string|null          $salesChannelId null when the record has no or several sales channels (products)
     */
    public function __construct(
        public SyncEntity $entity,
        public string $entityId,
        public string $connectionId,
        public RemoteType $remoteType,
        public string $remoteId,
        public array $remoteRefs,
        public ?string $salesChannelId,
    ) {
    }
}
