<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Resync;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Log\LogCategory;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Starts a resync run of one connection (optionally one sales channel and some remote types). The
 * run walks the records of the connection's sales channels on the bulk lane and queues every record
 * whose payload changed; with $force the sent payloads are forgotten first, so everything is sent again.
 */
final readonly class ConnectionResyncer
{
    public function __construct(
        private SyncRunStore $runs,
        private SyncDispatcher $dispatcher,
        private RecordChangeProcessor $processor,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<RemoteType> $types empty: every remote type with a payload builder
     *
     * @return string|null run id; null when nothing can be synced or (automatic runs) a run is already active
     */
    public function start(string $connectionId, ?string $salesChannelId, array $types, bool $force, ResyncTrigger $trigger): ?string
    {
        $connectionId = strtolower($connectionId);
        $salesChannelId = $salesChannelId === null ? null : strtolower($salesChannelId);
        $types = $this->resolveTypes($types);
        if ($types === []) {
            return null;
        }
        if ($trigger === ResyncTrigger::Auto && $this->runs->hasActive($connectionId, $salesChannelId)) {
            return null;
        }

        $runId = $this->runs->create($connectionId, $salesChannelId, array_map(static fn (RemoteType $type): string => $type->value, $types), $force, $trigger, new \DateTimeImmutable());
        $this->dispatcher->dispatch(new ConnectionResyncMessage($runId));
        $this->logger->info('ActiveCampaign resync started', [
            'audit' => true,
            'category' => LogCategory::Admin->value,
            'code' => 'resync_' . $trigger->value,
            'connectionId' => $connectionId,
            'salesChannelId' => $salesChannelId,
            'types' => array_map(static fn (RemoteType $type): string => $type->value, $types),
            'force' => $force,
        ]);

        return $runId;
    }

    /**
     * Remote types synced by the modules.
     *
     * @param list<Module> $modules
     *
     * @return list<RemoteType>
     */
    public function typesForModules(array $modules): array
    {
        $types = [];
        foreach (SyncEntity::cases() as $entity) {
            foreach (RecordChangeProcessor::remoteTypes($entity) as $type) {
                if (\in_array($this->processor->module($entity, $type), $modules, true)) {
                    $types[] = $type;
                }
            }
        }

        return array_values(array_unique($types, \SORT_REGULAR));
    }

    /**
     * Entities to walk for the remote types, in a fixed order.
     *
     * @param list<RemoteType> $types
     *
     * @return list<SyncEntity>
     */
    public function entitiesFor(array $types): array
    {
        $entities = [];
        foreach (SyncEntity::cases() as $entity) {
            foreach ($types as $type) {
                if (\in_array($type, RecordChangeProcessor::remoteTypes($entity), true) && $this->processor->module($entity, $type) !== null) {
                    $entities[] = $entity;

                    break;
                }
            }
        }

        return $entities;
    }

    /**
     * Remote types a run with these types would sync (those with a payload builder).
     *
     * @param list<RemoteType> $types empty: every remote type
     *
     * @return list<RemoteType>
     */
    public function resolveTypes(array $types): array
    {
        $result = [];
        foreach ($types === [] ? RemoteType::cases() : $types as $type) {
            foreach (SyncEntity::cases() as $entity) {
                if (\in_array($type, RecordChangeProcessor::remoteTypes($entity), true) && $this->processor->module($entity, $type) !== null) {
                    $result[] = $type;

                    break;
                }
            }
        }

        return array_values(array_unique($result, \SORT_REGULAR));
    }
}
