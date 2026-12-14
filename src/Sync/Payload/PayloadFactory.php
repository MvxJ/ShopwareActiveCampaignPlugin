<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Payload;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Engine\SyncProcessorRegistry;
use Mvx\ActiveCampaign\Sync\State\PayloadHasher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Builds final payloads: builder, then ActiveCampaignPayloadBuiltEvent per record, then the hash.
 * Queue handlers and indexers must both use it, so changes made by listeners are part of the hash.
 */
final readonly class PayloadFactory
{
    public function __construct(
        private SyncProcessorRegistry $registry,
        private EventDispatcherInterface $eventDispatcher,
        private PayloadHasher $hasher,
    ) {
    }

    /**
     * @param list<string> $entityIds
     *
     * @return array<string, BuiltPayload|SkipReason> keyed by entity id; missing ids are gone
     */
    public function build(SyncEntity $entity, RemoteType $remoteType, array $entityIds, ConnectionEntity $connection, Context $context): array
    {
        $builder = $this->registry->builder($entity, $remoteType);
        if ($builder === null) {
            return array_fill_keys($entityIds, new SkipReason(SkipReason::NO_BUILDER));
        }

        $results = [];
        foreach ($builder->build($entityIds, $connection, $context) as $entityId => $draft) {
            $entityId = (string) $entityId;
            if ($draft instanceof SkipReason) {
                $results[$entityId] = $draft;

                continue;
            }

            $event = new ActiveCampaignPayloadBuiltEvent($entity, $remoteType, $entityId, $connection, $draft->salesChannelId, $draft->payload, $context);
            $this->eventDispatcher->dispatch($event);

            $results[$entityId] = $event->getSkipReason()
                ?? new BuiltPayload($entityId, $draft->salesChannelId, $event->getPayload(), $this->hasher->hash($event->getPayload()));
        }

        return $results;
    }

    public function module(SyncEntity $entity, RemoteType $remoteType): ?Module
    {
        return $this->registry->builder($entity, $remoteType)?->module();
    }
}
