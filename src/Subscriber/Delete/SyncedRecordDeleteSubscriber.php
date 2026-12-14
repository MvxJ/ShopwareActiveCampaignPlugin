<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\Delete;

use Mvx\ActiveCampaign\Indexer\ChannelConnectionMap;
use Mvx\ActiveCampaign\Indexer\RootIdResolver;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityDeleteEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Reads the remote ids of deleted records before the delete (the foreign keys remove the sync
 * state together with the record) and dispatches SyncedRecordsDeletedEvent once the delete
 * succeeded. A failed delete dispatches nothing; deletes in a draft version are ignored.
 *
 * Shopware's CustomerDeletedEvent cannot be used for this: it is dispatched after the delete.
 */
final readonly class SyncedRecordDeleteSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private SyncStateStore $store,
        private ChannelConnectionMap $channels,
        private RootIdResolver $resolver,
        private EventDispatcherInterface $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [EntityDeleteEvent::class => 'beforeDelete'];
    }

    public function beforeDelete(EntityDeleteEvent $event): void
    {
        try {
            $records = [];
            $deleted = [];
            foreach (SyncEntity::cases() as $entity) {
                $ids = self::liveIds($event, $entity->value, $entity->versionColumn() !== null);
                if ($entity === SyncEntity::Product && $ids !== []) {
                    // variants go with their parent (database cascade), their catalog products too
                    $ids = array_values(array_unique([...$ids, ...$this->resolver->variantsOf($ids)]));
                }
                $deleted[$entity->value] = $ids;
            }
            // custom object records of children removed by the database cascade (or SET NULL of reviews)
            $cascaded = $this->resolver->cascadedChildren(
                self::liveIds($event, 'customer_wishlist', false),
                $deleted[SyncEntity::Customer->value],
                $deleted[SyncEntity::Product->value],
            );
            foreach ($cascaded as $entity => $ids) {
                $deleted[$entity] = array_values(array_unique([...$deleted[$entity] ?? [], ...$ids]));
            }
            foreach (SyncEntity::cases() as $entity) {
                array_push($records, ...$this->capture($entity, $deleted[$entity->value] ?? []));
            }
        } catch (\Throwable $e) {
            $this->logger->error('Sync state of deleted records could not be read: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return;
        }

        if ($records === []) {
            return;
        }

        $context = $event->getContext();
        $event->addSuccess(fn () => $this->dispatcher->dispatch(new SyncedRecordsDeletedEvent($records, $context)));
    }

    /**
     * @param list<string> $ids
     *
     * @return list<DeletedSyncRecord>
     */
    private function capture(SyncEntity $entity, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = array_values(array_filter($this->store->findForEntities($entity, $ids), static fn ($row): bool => $row->remoteId !== null));
        if ($rows === []) {
            return [];
        }

        $channels = $this->channels->salesChannelsOf($entity, array_values(array_unique(array_map(static fn ($row): string => $row->entityId, $rows))));
        $records = [];
        foreach ($rows as $row) {
            $recordChannels = $channels[$row->entityId] ?? [];
            $records[] = new DeletedSyncRecord(
                $entity,
                $row->entityId,
                $row->connectionId,
                $row->remoteType,
                (string) $row->remoteId,
                $row->remoteRefs,
                \count($recordChannels) === 1 ? $recordChannels[0] : null,
            );
        }

        return $records;
    }

    /**
     * Hex ids of the deleted live records of the entity. EntityDeleteEvent::getIds() drops the
     * version, so the commands are read.
     *
     * @return list<string>
     */
    private static function liveIds(EntityDeleteEvent $event, string $entityName, bool $versioned): array
    {
        $versionColumn = $versioned ? 'version_id' : null;
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $ids = [];
        foreach ($event->getCommands() as $command) {
            if (!$command instanceof DeleteCommand || $command->getEntityName() !== $entityName) {
                continue;
            }
            $primaryKey = $command->getPrimaryKey();
            $id = $primaryKey['id'] ?? null;
            if (!\is_string($id) || ($versionColumn !== null && ($primaryKey[$versionColumn] ?? null) !== $live)) {
                continue;
            }
            $ids[] = Uuid::fromBytesToHex($id);
        }

        return array_values(array_unique($ids));
    }
}
