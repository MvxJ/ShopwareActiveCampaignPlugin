<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Ecom\Delete\DeleteEcomRecordMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityDeleteEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * The orders of a deleted customer stay in Shopware (the order keeps a copy of the customer data), but
 * with delete mode "delete" their e-commerce orders are deleted in ActiveCampaign too. The order sync
 * states are read before the delete; after it succeeded the deletes are queued and the states marked
 * (remoteRefs.deleted), so the order delete reaction does not repeat them. Later order changes are
 * skipped by the ErasureGuard.
 */
final readonly class CustomerOrderCollector implements EventSubscriberInterface
{
    public function __construct(
        private Connection $connection,
        private ContactSettingsProvider $settings,
        private SyncDispatcher $dispatcher,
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
        $customerIds = [];
        foreach ($event->getCommands() as $command) {
            $id = $command->getPrimaryKey()['id'] ?? null;
            if ($command instanceof DeleteCommand && $command->getEntityName() === 'customer' && \is_string($id)) {
                $customerIds[] = $id;
            }
        }
        if ($customerIds === []) {
            return;
        }

        try {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT s.`id`, LOWER(HEX(s.`connection_id`)) AS `connection_id`, s.`remote_id`, s.`remote_refs`
                 FROM `activecampaign_sync_state` s
                 JOIN `order_customer` oc ON oc.`order_id` = s.`order_id` AND oc.`order_version_id` = s.`order_version_id` AND oc.`version_id` = :live
                 WHERE s.`remote_type` = :type AND s.`remote_id` IS NOT NULL AND s.`order_version_id` = :live AND oc.`customer_id` IN (:customers)',
                ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'type' => RemoteType::EcomOrder->value, 'customers' => $customerIds],
                ['customers' => ArrayParameterType::BINARY],
            );
        } catch (\Throwable $e) {
            $this->logger->error('Orders of deleted customers could not be read: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return;
        }

        $orders = [];
        foreach ($rows as $row) {
            $refs = \is_string($row['remote_refs']) ? json_decode($row['remote_refs'], true) : null;
            $connectionId = $row['connection_id'];
            if (!\is_string($connectionId) || !\is_string($row['id']) || !is_numeric($row['remote_id']) || (\is_array($refs) && ($refs['deleted'] ?? false) === true)
                || $this->settings->forConnection($connectionId)->deleteMode !== ContactDeleteMode::Delete) {
                continue;
            }
            $orders[] = ['stateId' => $row['id'], 'connectionId' => $connectionId, 'remoteId' => (string) $row['remote_id']];
        }
        if ($orders !== []) {
            $event->addSuccess(fn () => $this->deleteOrders($orders));
        }
    }

    /**
     * @param list<array{stateId: string, connectionId: string, remoteId: string}> $orders
     */
    private function deleteOrders(array $orders): void
    {
        foreach ($orders as $order) {
            try {
                $this->dispatcher->dispatch(new DeleteEcomRecordMessage($order['connectionId'], DeleteEcomRecordMessage::ORDER, $order['remoteId']));
                $this->connection->executeStatement(
                    'UPDATE `activecampaign_sync_state` SET `remote_refs` = JSON_SET(COALESCE(`remote_refs`, JSON_OBJECT()), \'$.deleted\', TRUE) WHERE `id` = ?',
                    [$order['stateId']],
                );
            } catch (\Throwable $e) {
                $this->logger->error('Order of a deleted customer could not be deleted: {message}', ['message' => $e->getMessage(), 'connectionId' => $order['connectionId'], 'exception' => $e]);
            }
        }
    }
}
