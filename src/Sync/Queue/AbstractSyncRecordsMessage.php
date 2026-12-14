<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * Sync of up to MAX_IDS records of one entity to one kind of remote object of a connection. Carries
 * ids only: the handler always builds the payload from the current data, so retries and coalesced
 * changes need no payload in the queue. Ids are hex.
 */
abstract readonly class AbstractSyncRecordsMessage implements ActiveCampaignMessageInterface
{
    public const MAX_IDS = 50;
    public const MAX_RATE_LIMIT_DEFERRALS = 20;

    /** @var list<string> */
    public array $entityIds;

    /**
     * @param list<string> $entityIds
     */
    final public function __construct(
        public string $connectionId,
        public SyncEntity $entity,
        array $entityIds,
        public Lane $lane = Lane::Live,
        public int $rateLimitDeferrals = 0,
    ) {
        $entityIds = array_values(array_unique($entityIds));
        if ($entityIds === [] || \count($entityIds) > self::MAX_IDS) {
            throw new \InvalidArgumentException(\sprintf('A sync message carries 1 to %d ids, %d given.', self::MAX_IDS, \count($entityIds)));
        }

        if (!\in_array($entity, static::entities(), true)) {
            throw new \InvalidArgumentException(\sprintf('%s does not sync %s records.', static::class, $entity->value));
        }

        $this->entityIds = $entityIds;
    }

    abstract public static function remoteType(): RemoteType;

    /**
     * @return list<SyncEntity>
     */
    abstract public static function entities(): array;

    /**
     * The same sync for other ids (e.g. the remaining ids after a rate limit).
     *
     * @param list<string> $entityIds
     */
    public function withIds(array $entityIds, ?int $rateLimitDeferrals = null): static
    {
        return new static($this->connectionId, $this->entity, $entityIds, $this->lane, $rateLimitDeferrals ?? $this->rateLimitDeferrals);
    }
}
