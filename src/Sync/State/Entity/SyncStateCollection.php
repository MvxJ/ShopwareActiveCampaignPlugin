<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State\Entity;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<SyncStateEntity>
 */
final class SyncStateCollection extends EntityCollection
{
    public function filterByConnectionId(string $connectionId): self
    {
        return $this->filter(static fn (SyncStateEntity $state): bool => $state->getConnectionId() === $connectionId);
    }

    public function findFor(string $connectionId, RemoteType $remoteType): ?SyncStateEntity
    {
        foreach ($this->getIterator() as $state) {
            if ($state->getConnectionId() === $connectionId && $state->getRemoteType() === $remoteType) {
                return $state;
            }
        }

        return null;
    }

    protected function getExpectedClass(): string
    {
        return SyncStateEntity::class;
    }
}
