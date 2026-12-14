<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State;

/**
 * Identifies one sync state row: a Shopware record, a connection and the kind of remote object.
 * Ids are hex.
 */
final readonly class SyncStateKey
{
    public function __construct(
        public SyncEntity $entity,
        public string $entityId,
        public string $connectionId,
        public RemoteType $remoteType,
    ) {
    }
}
