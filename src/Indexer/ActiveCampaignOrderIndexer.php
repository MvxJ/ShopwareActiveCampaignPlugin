<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexer;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexingMessage;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * DeepData e-commerce orders (live version). Order, payment and delivery states are part of the
 * payload, so state transitions (they write stateId) travel through this indexer.
 *
 * Watched: order, order_line_item, order_transaction, order_delivery, order_address, order_customer.
 * Writes in a draft version (order edited in the administration) are ignored until the merge.
 */
final class ActiveCampaignOrderIndexer extends EntityIndexer
{
    use SyncIndexerBehaviour;

    public const NAME = 'activecampaign.order';

    private const ORDER = 'order';

    /** @var array<string, string> child entity => table */
    private const CHILDREN = [
        'order_line_item' => 'order_line_item',
        'order_transaction' => 'order_transaction',
        'order_delivery' => 'order_delivery',
        'order_address' => 'order_address',
        'order_customer' => 'order_customer',
    ];

    public function getName(): string
    {
        return self::NAME;
    }

    protected function targets(): array
    {
        return [[SyncEntity::Order, RemoteType::EcomOrder], [SyncEntity::Order, RemoteType::Deal]];
    }

    protected function collect(EntityWrittenContainerEvent $event): array
    {
        $orders = [WrittenIds::fromEvent($event, 'order')];
        foreach (self::CHILDREN as $entity => $table) {
            $ids = WrittenIds::fromEvent($event, $entity);
            if ($ids !== []) {
                $orders[] = $this->resolver->lookup($table, 'order_id', $ids, 'order_version_id');
            }
        }

        return array_filter([self::ORDER => self::merge(...$orders)]);
    }

    protected function processKind(string $kind, array $ids, Lane $lane, EntityIndexingMessage $message): IndexingOutcome
    {
        return $kind === self::ORDER
            ? $this->processor->process(SyncEntity::Order, $ids, $lane, [RemoteType::EcomOrder, RemoteType::Deal])
            : new IndexingOutcome();
    }

    protected function phases(): array
    {
        return [
            self::ORDER => [
                'sql' => 'SELECT o.`id` FROM `order` o WHERE o.`version_id` = :live AND o.`sales_channel_id` IN (:channels)',
                'idColumn' => 'o.`id`',
                'targets' => $this->targets(),
                'parameters' => ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ],
        ];
    }
}
