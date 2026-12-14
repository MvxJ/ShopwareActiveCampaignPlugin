<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\SalesChannelApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexer;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexerRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexingMessage;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;
use Shopware\Core\Framework\Struct\ArrayEntity;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Common part of the ActiveCampaign indexers (a trait: Shopware requires indexers to extend
 * EntityIndexer directly). An indexer never calls ActiveCampaign: it turns
 * written records into root record ids ("kinds" such as customer or newsletter_recipient) and hands
 * them to RecordChangeProcessor, which queues only changed payloads.
 *
 *  - update(): ids of the write (live version only); null when nothing is synced at all. Runs inline
 *    for small admin writes, on the queue for more than 50 ids, for Store API writes
 *    (checkout, registration) and with the `indexing-behavior: use-queue-indexing` header.
 *  - handle(): Live lane for single changes, Bulk lane for full reindexing and more than
 *    `mvx_active_campaign.indexer.bulk_threshold` ids.
 *  - iterate(): keyset pages (ordered by id) of the root records in sales channels where one of the
 *    indexer's modules runs; nothing at all without such a channel.
 *
 * Message data are "kind:id" strings, so one message can carry several kinds.
 */
trait SyncIndexerBehaviour
{
    /** Writes with more ids are indexed on the queue. */
    private static int $liveLimit = 50;

    public function __construct(
        protected readonly RecordChangeProcessor $processor,
        protected readonly ChannelConnectionMap $channels,
        protected readonly RootIdResolver $resolver,
        protected readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly int $batchSize,
        private readonly int $bulkThreshold,
    ) {
    }

    public function getDecorated(): EntityIndexer
    {
        throw new DecorationPatternException(self::class);
    }

    public function update(EntityWrittenContainerEvent $event): ?EntityIndexingMessage
    {
        if (WrittenIds::isDraft($event) || $this->skippedBy($event->getContext()) || !$this->mayBeActive()) {
            return null;
        }

        $data = self::encode($this->collect($event));
        if ($data === []) {
            return null;
        }

        $forceQueue = \count($data) > self::$liveLimit || $event->getContext()->getSource() instanceof SalesChannelApiSource;

        return new EntityIndexingMessage($data, null, $event->getContext(), $forceQueue);
    }

    public function handle(EntityIndexingMessage $message): void
    {
        if (!$message->allow($this->getName())) {
            return;
        }

        $data = $message->getData();
        $kinds = self::decode(\is_array($data) ? array_values($data) : []);
        if ($kinds === []) {
            return;
        }

        $started = hrtime(true);
        $total = array_sum(array_map('count', $kinds));
        $lane = $message->isFullIndexing || $total > $this->bulkThreshold ? Lane::Bulk : Lane::Live;

        $outcome = new IndexingOutcome();
        foreach ($kinds as $kind => $ids) {
            $outcome->add($this->processKind($kind, $ids, $lane, $message));
        }

        $this->logger->info('ActiveCampaign indexer handled', [
            'indexer' => $this->getName(),
            'fullIndexing' => $message->isFullIndexing,
            'lane' => $lane->value,
            'ids' => $total,
            'counts' => $outcome->toArray(),
            'durationMs' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);
    }

    /**
     * @param array{offset?: int|null, kind?: string, lastId?: string|null}|null $offset
     */
    public function iterate(?array $offset): ?EntityIndexingMessage
    {
        if (!$this->isActive()) {
            return null;
        }

        $phases = $this->phases();
        $kind = $offset['kind'] ?? array_key_first($phases);
        $lastId = $offset['lastId'] ?? null;
        while ($kind !== null && isset($phases[$kind])) {
            $ids = $this->page($phases[$kind], $lastId, $this->batchSize);
            if ($ids !== []) {
                return new EntityIndexingMessage(
                    self::encode([$kind => $ids]),
                    ['offset' => null, 'kind' => $kind, 'lastId' => $ids[array_key_last($ids)]],
                    Context::createCLIContext(),
                );
            }

            $kind = self::nextKey($phases, $kind);
            $lastId = null;
        }

        return null;
    }

    public function getTotal(): int
    {
        if (!$this->isActive()) {
            return 0;
        }

        $total = 0;
        foreach ($this->phases() as $phase) {
            $channels = $this->enabledChannels($phase['targets']);
            if ($channels === []) {
                continue;
            }
            $count = $this->connection->fetchOne(
                'SELECT COUNT(*) FROM (' . $phase['sql'] . ') AS `records`',
                ['channels' => Uuid::fromHexToBytesList($channels)] + ($phase['parameters'] ?? []),
                ['channels' => ArrayParameterType::BINARY],
            );
            $total += is_numeric($count) ? (int) $count : 0;
        }

        return $total;
    }

    /**
     * Root record ids of the write, keyed by kind.
     *
     * @return array<string, list<string>>
     */
    abstract protected function collect(EntityWrittenContainerEvent $event): array;

    /**
     * @param list<string> $ids
     */
    abstract protected function processKind(string $kind, array $ids, Lane $lane, EntityIndexingMessage $message): IndexingOutcome;

    /**
     * Full reindex: per kind, a query of the ids of all root records in the given channels
     * (`:channels`), without ORDER BY and LIMIT (the indexer adds the keyset), and the (entity,
     * remote type) pairs whose enabled channels count.
     *
     * @return array<string, array{sql: string, idColumn: string, targets: list<array{SyncEntity, RemoteType}>, parameters?: array<string, mixed>}>
     */
    abstract protected function phases(): array;

    /**
     * (entity, remote type) pairs this indexer syncs.
     *
     * @return list<array{SyncEntity, RemoteType}>
     */
    abstract protected function targets(): array;

    /**
     * Cheap check for every write: a target has a payload builder and a sales channel is assigned to
     * a connection. The module gate is applied in handle(); it is not asked here, so a write that
     * changes a connection does not memoize the connection's state before the write is complete.
     */
    protected function mayBeActive(): bool
    {
        return $this->modules($this->targets()) !== [] && $this->channels->hasAssignedChannels();
    }

    /**
     * True when at least one target has a payload builder and runs in a sales channel.
     */
    protected function isActive(): bool
    {
        return $this->enabledChannels($this->targets()) !== [];
    }

    /**
     * @param list<array{SyncEntity, RemoteType}> $targets
     *
     * @return list<string>
     */
    protected function enabledChannels(array $targets): array
    {
        $channels = [];
        foreach ($this->modules($targets) as $module) {
            foreach ($this->channels->enabledChannels($module) as $channel) {
                $channels[$channel] = true;
            }
        }

        return array_map('strval', array_keys($channels));
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string>
     */
    protected static function merge(array ...$ids): array
    {
        return array_values(array_unique(array_merge(...$ids)));
    }

    /**
     * @param array<string, list<string>> $kinds
     *
     * @return list<string>
     */
    protected static function encode(array $kinds): array
    {
        $data = [];
        foreach ($kinds as $kind => $ids) {
            foreach (array_unique($ids) as $id) {
                $data[] = $kind . ':' . $id;
            }
        }

        return $data;
    }

    /**
     * @param list<mixed> $data
     *
     * @return array<string, list<string>>
     */
    protected static function decode(array $data): array
    {
        $kinds = [];
        foreach ($data as $entry) {
            if (!\is_string($entry) || !str_contains($entry, ':')) {
                continue;
            }
            [$kind, $id] = explode(':', $entry, 2);
            if (Uuid::isValid($id)) {
                $kinds[$kind][] = $id;
            }
        }

        return $kinds;
    }

    /**
     * @param list<array{SyncEntity, RemoteType}> $targets
     *
     * @return list<Module>
     */
    private function modules(array $targets): array
    {
        $modules = [];
        foreach ($targets as [$entity, $remoteType]) {
            $module = $this->processor->module($entity, $remoteType);
            if ($module !== null) {
                $modules[$module->value] = $module;
            }
        }

        return array_values($modules);
    }

    /**
     * @param array{sql: string, idColumn: string, targets: list<array{SyncEntity, RemoteType}>, parameters?: array<string, mixed>} $phase
     *
     * @return list<string>
     */
    private function page(array $phase, ?string $lastId, int $limit): array
    {
        $channels = $this->enabledChannels($phase['targets']);
        if ($channels === []) {
            return [];
        }

        $sql = $phase['sql'];
        $parameters = ['channels' => Uuid::fromHexToBytesList($channels)] + ($phase['parameters'] ?? []);
        if ($lastId !== null) {
            $sql .= ' AND ' . $phase['idColumn'] . ' > :lastId';
            $parameters['lastId'] = Uuid::fromHexToBytes($lastId);
        }

        $ids = $this->connection->fetchFirstColumn(
            $sql . ' ORDER BY ' . $phase['idColumn'] . ' LIMIT ' . max(1, $limit),
            $parameters,
            ['channels' => ArrayParameterType::BINARY],
        );

        return array_values(array_filter(
            array_map(static fn (mixed $id): ?string => \is_string($id) ? Uuid::fromBytesToHex($id) : null, $ids),
            'is_string',
        ));
    }

    /**
     * The `indexing-skip` header names this indexer (Shopware only filters options by it).
     */
    private function skippedBy(Context $context): bool
    {
        $skip = $context->getExtension(EntityIndexerRegistry::EXTENSION_INDEXER_SKIP);
        if (!$skip instanceof ArrayEntity) {
            return false;
        }

        $skips = $skip->get('skips');

        return \is_array($skips) && \in_array($this->getName(), $skips, true);
    }

    /**
     * @param array<string, mixed> $array
     */
    private static function nextKey(array $array, string $key): ?string
    {
        $keys = array_keys($array);
        $index = array_search($key, $keys, true);

        return $index === false ? null : ($keys[$index + 1] ?? null);
    }
}
