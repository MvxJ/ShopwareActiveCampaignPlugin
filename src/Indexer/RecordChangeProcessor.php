<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Payload\BuiltPayload;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The one way to queue a record change: current payload, hash, sync state, message. Used by the
 * indexers and by any other code that needs a record re-synced (subscribers, administration,
 * command line); never call SyncDispatcher::dispatchRecords() for record changes directly.
 *
 * Per chunk of records and remote type:
 *  1. sales channels of the records (one query) and the connection per channel
 *     (ConnectionModuleGate: module flag, connection switch, plan). Gated records get no state and
 *     no message.
 *  2. payloads from PayloadFactory with a fixed system context, so the hash equals the one the
 *     queue handler computes. A remote type without a payload builder is skipped entirely.
 *  3. SyncStateStore::markPendingMany(): only changed payloads (ChangeDecision::Enqueue) are
 *     dispatched, as messages of up to 50 ids on the given lane.
 *
 * It never calls ActiveCampaign.
 */
final readonly class RecordChangeProcessor
{
    /** @var array<string, list<RemoteType>> */
    private const REMOTE_TYPES = [
        SyncEntity::Customer->value => [RemoteType::Contact, RemoteType::EcomCustomer, RemoteType::Account],
        SyncEntity::NewsletterRecipient->value => [RemoteType::Contact],
        SyncEntity::Order->value => [RemoteType::EcomOrder, RemoteType::Deal],
        SyncEntity::Product->value => [RemoteType::Product],
        SyncEntity::WishlistProduct->value => [RemoteType::CustomObjectRecord],
        SyncEntity::ProductReview->value => [RemoteType::CustomObjectRecord],
    ];

    public function __construct(
        private PayloadFactory $payloadFactory,
        private SyncStateStore $store,
        private SyncDispatcher $dispatcher,
        private ChannelConnectionMap $channels,
        #[Autowire(param: 'mvx_active_campaign.indexer.batch_size')]
        private int $batchSize = 200,
    ) {
    }

    /**
     * Remote types a record of the entity is synced as (with or without a payload builder).
     *
     * @return list<RemoteType>
     */
    public static function remoteTypes(SyncEntity $entity): array
    {
        return self::REMOTE_TYPES[$entity->value];
    }

    /**
     * Module of the payload builder of the entity and remote type; null without a builder.
     */
    public function module(SyncEntity $entity, RemoteType $remoteType): ?Module
    {
        return $this->payloadFactory->module($entity, $remoteType);
    }

    /**
     * True when at least one remote type of the entity has a payload builder.
     */
    public function isSynced(SyncEntity $entity, ?RemoteType $remoteType = null): bool
    {
        foreach ($remoteType === null ? self::remoteTypes($entity) : [$remoteType] as $type) {
            if ($this->payloadFactory->module($entity, $type) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Queues the records whose payload changed.
     *
     * @param list<string>          $entityIds   hex ids, live version
     * @param Lane                  $lane        Live for single changes, Bulk for imports and reindexing
     * @param list<RemoteType>|null $remoteTypes defaults to every remote type of the entity
     */
    public function process(SyncEntity $entity, array $entityIds, Lane $lane = Lane::Live, ?array $remoteTypes = null): IndexingOutcome
    {
        $outcome = new IndexingOutcome();
        $remoteTypes = array_values(array_filter(
            $remoteTypes ?? self::remoteTypes($entity),
            fn (RemoteType $type): bool => \in_array($type, self::remoteTypes($entity), true) && $this->isSynced($entity, $type),
        ));
        $entityIds = array_values(array_unique(array_map('strtolower', $entityIds)));
        if ($remoteTypes === [] || $entityIds === []) {
            return $outcome;
        }

        $context = Context::createCLIContext();
        $now = new \DateTimeImmutable();
        foreach (array_chunk($entityIds, max(1, $this->batchSize)) as $chunk) {
            $channels = $this->channels->salesChannelsOf($entity, $chunk);
            $outcome->gone += \count($chunk) - \count(array_intersect_key(array_flip($chunk), $channels));

            foreach ($remoteTypes as $remoteType) {
                $this->processChunk($entity, $remoteType, $channels, $lane, $context, $now, $outcome);
            }
        }

        return $outcome;
    }

    /**
     * @param array<string, list<string>> $channels sales channels keyed by entity id
     */
    private function processChunk(
        SyncEntity $entity,
        RemoteType $remoteType,
        array $channels,
        Lane $lane,
        Context $context,
        \DateTimeImmutable $now,
        IndexingOutcome $outcome,
    ): void {
        $module = $this->payloadFactory->module($entity, $remoteType);
        if ($module === null) {
            return;
        }

        /** @var array<string, ConnectionEntity> $connections */
        $connections = [];
        /** @var array<string, array<string, true>> $idsByConnection */
        $idsByConnection = [];
        foreach ($channels as $entityId => $salesChannelIds) {
            $targeted = false;
            foreach ($salesChannelIds as $salesChannelId) {
                $connection = $this->channels->connectionFor($module, $salesChannelId);
                if ($connection !== null) {
                    $connections[$connection->getId()] = $connection;
                    $idsByConnection[$connection->getId()][(string) $entityId] = true;
                    $targeted = true;
                }
            }
            if (!$targeted) {
                ++$outcome->gated;
            }
        }

        foreach ($idsByConnection as $connectionId => $ids) {
            $ids = array_map('strval', array_keys($ids));
            $built = $this->payloadFactory->build($entity, $remoteType, $ids, $connections[$connectionId], $context);

            $hashes = [];
            foreach ($ids as $entityId) {
                $payload = $built[$entityId] ?? null;
                if ($payload instanceof BuiltPayload) {
                    $hashes[$entityId] = $payload->hash;
                } elseif ($payload === null) {
                    ++$outcome->gone;
                } else {
                    ++$outcome->skipped;
                }
            }

            $enqueue = [];
            foreach ($this->store->markPendingMany($entity, $remoteType, (string) $connectionId, $hashes, $now) as $entityId => $decision) {
                if ($decision->shouldDispatch()) {
                    $enqueue[] = (string) $entityId;
                } else {
                    ++$outcome->unchanged;
                }
            }

            $outcome->enqueued += \count($enqueue);
            $outcome->messages += $this->dispatcher->dispatchRecords($entity, $remoteType, (string) $connectionId, $enqueue, $lane);
        }
    }
}
