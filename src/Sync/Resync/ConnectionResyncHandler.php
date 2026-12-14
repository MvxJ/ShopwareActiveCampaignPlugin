<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Resync;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Walks the records of a resync run in id order (keyset per entity, sales channels of the connection
 * or the run's channel) and hands them to RecordChangeProcessor on the bulk lane. Each message
 * handles at most STEP_SIZE records and queues the next step, so a long run never blocks a worker.
 */
#[AsMessageHandler]
final readonly class ConnectionResyncHandler
{
    public const STEP_SIZE = 1000;

    public function __construct(
        private SyncRunStore $runs,
        private ConnectionResyncer $resyncer,
        private RecordChangeProcessor $processor,
        private SyncStateStore $states,
        private SyncDispatcher $dispatcher,
        private Connection $connection,
        #[Autowire(param: 'mvx_active_campaign.indexer.batch_size')]
        private int $batchSize = 200,
    ) {
    }

    public function __invoke(ConnectionResyncMessage $message): void
    {
        $run = $this->runs->find($message->runId);
        if ($run === null || \in_array($run['status'], [SyncRunStore::STATUS_DONE, SyncRunStore::STATUS_FAILED], true)) {
            return;
        }

        /** @var list<string> $typeValues */
        $typeValues = $run['types'];
        $types = array_values(array_filter(array_map(RemoteType::tryFrom(...), $typeValues)));
        $entities = $this->resyncer->entitiesFor($types);
        $connectionId = self::toString($run['connectionId']);
        $channels = $this->channels($connectionId, \is_string($run['salesChannelId']) ? $run['salesChannelId'] : null);

        if ($run['status'] === SyncRunStore::STATUS_QUEUED) {
            $total = 0;
            foreach ($entities as $entity) {
                $total += $this->count($entity, $channels);
            }
            $this->runs->start($message->runId, $total, new \DateTimeImmutable());
        }

        $entityIndex = $message->entityIndex;
        $lastId = $message->lastId;
        $budget = self::STEP_SIZE;
        try {
            while ($budget > 0 && isset($entities[$entityIndex]) && $channels !== []) {
                $entity = $entities[$entityIndex];
                $ids = $this->page($entity, $channels, $lastId, min($budget, max(1, $this->batchSize)));
                if ($ids === []) {
                    ++$entityIndex;
                    $lastId = '';

                    continue;
                }

                $entityTypes = array_values(array_filter($types, static fn (RemoteType $type): bool => \in_array($type, RecordChangeProcessor::remoteTypes($entity), true)));
                if ($run['force'] === true) {
                    $this->states->resetEntities($entity, $ids, $connectionId, $entityTypes);
                }
                $this->processor->process($entity, $ids, Lane::Bulk, $entityTypes);
                $this->runs->advance($message->runId, \count($ids));
                $budget -= \count($ids);
                $lastId = $ids[\count($ids) - 1];
            }
        } catch (\Doctrine\DBAL\Exception $error) {
            throw $error;
        } catch (\Throwable $error) {
            $this->runs->finish($message->runId, $error->getMessage(), new \DateTimeImmutable());

            return;
        }

        if (isset($entities[$entityIndex]) && $channels !== []) {
            $this->dispatcher->dispatch(new ConnectionResyncMessage($message->runId, $entityIndex, $lastId));

            return;
        }

        $this->runs->finish($message->runId, null, new \DateTimeImmutable());
    }

    /**
     * @return list<string> sales channel ids (bytes) of the run
     */
    private function channels(string $connectionId, ?string $salesChannelId): array
    {
        $sql = 'SELECT `sales_channel_id` FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = :connectionId';
        $parameters = ['connectionId' => Uuid::fromHexToBytes($connectionId)];
        if ($salesChannelId !== null) {
            $sql .= ' AND `sales_channel_id` = :salesChannelId';
            $parameters['salesChannelId'] = Uuid::fromHexToBytes($salesChannelId);
        }

        return array_values(array_filter($this->connection->fetchFirstColumn($sql, $parameters), 'is_string'));
    }

    /**
     * @param list<string> $channels
     */
    private function count(SyncEntity $entity, array $channels): int
    {
        if ($channels === []) {
            return 0;
        }
        [$from, $where, $parameters] = self::query($entity, $channels);

        return self::toInt($this->connection->fetchOne('SELECT COUNT(DISTINCT r.`id`) FROM ' . $from . ' WHERE ' . $where, $parameters, ['channels' => ArrayParameterType::BINARY]));
    }

    /**
     * @param list<string> $channels
     *
     * @return list<string> hex ids after $lastId
     */
    private function page(SyncEntity $entity, array $channels, string $lastId, int $limit): array
    {
        [$from, $where, $parameters] = self::query($entity, $channels);
        if ($lastId !== '') {
            $where .= ' AND r.`id` > :lastId';
            $parameters['lastId'] = Uuid::fromHexToBytes($lastId);
        }

        $ids = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(r.`id`)) AS id FROM ' . $from . ' WHERE ' . $where . ' ORDER BY id LIMIT ' . $limit,
            $parameters,
            ['channels' => ArrayParameterType::BINARY],
        );

        return array_values(array_filter($ids, 'is_string'));
    }

    /**
     * @param list<string> $channels
     *
     * @return array{string, string, array<string, mixed>}
     */
    private static function query(SyncEntity $entity, array $channels): array
    {
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);

        return match ($entity) {
            SyncEntity::Customer => ['`customer` r', 'r.`sales_channel_id` IN (:channels)', ['channels' => $channels]],
            SyncEntity::NewsletterRecipient => ['`newsletter_recipient` r', 'r.`sales_channel_id` IN (:channels)', ['channels' => $channels]],
            SyncEntity::Order => ['`order` r', 'r.`version_id` = :live AND r.`sales_channel_id` IN (:channels)', ['channels' => $channels, 'live' => $live]],
            SyncEntity::Product => [
                '`product` r INNER JOIN `product_visibility` pv ON pv.`product_id` IN (r.`id`, r.`parent_id`) AND pv.`product_version_id` = r.`version_id`',
                'r.`version_id` = :live AND pv.`sales_channel_id` IN (:channels)',
                ['channels' => $channels, 'live' => $live],
            ],
            SyncEntity::WishlistProduct => [
                '`customer_wishlist_product` r INNER JOIN `customer_wishlist` w ON w.`id` = r.`customer_wishlist_id`',
                'w.`sales_channel_id` IN (:channels)',
                ['channels' => $channels],
            ],
            SyncEntity::ProductReview => ['`product_review` r', 'r.`customer_id` IS NOT NULL AND r.`sales_channel_id` IN (:channels)', ['channels' => $channels]],
        };
    }

    private static function toString(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
