<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Contact\Insight\ContactInsightReader;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Log\LogCategory;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * ActiveCampaign data of a customer (live, cached) and of an order (stored sync state only) for the
 * detail pages, and "sync now" for both.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class RecordInsightController
{
    public function __construct(
        private ContactInsightReader $contacts,
        private ConnectionResolver $resolver,
        private SyncStateStore $states,
        private RecordChangeProcessor $processor,
        private Connection $connection,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/customer/{customerId}',
        name: 'api.action.mvx-active-campaign.customer',
        requirements: ['customerId' => '[0-9a-fA-F]{32}'],
        defaults: ['_acl' => ['customer:read', 'activecampaign_sync_state:read']],
        methods: ['GET'],
    )]
    public function customer(string $customerId, Context $context): JsonResponse
    {
        $data = $this->contacts->read(strtolower($customerId), $context);

        return $data === null ? self::error('Customer not found.', Response::HTTP_NOT_FOUND) : new JsonResponse($data);
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/customer/{customerId}/sync',
        name: 'api.action.mvx-active-campaign.customer.sync',
        requirements: ['customerId' => '[0-9a-fA-F]{32}'],
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function syncCustomer(string $customerId, Context $context): JsonResponse
    {
        return $this->syncNow(SyncEntity::Customer, strtolower($customerId), 'customer', $context);
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/order/{orderId}',
        name: 'api.action.mvx-active-campaign.order',
        requirements: ['orderId' => '[0-9a-fA-F]{32}'],
        defaults: ['_acl' => ['order:read', 'activecampaign_sync_state:read']],
        methods: ['GET'],
    )]
    public function order(string $orderId, Context $context): JsonResponse
    {
        $orderId = strtolower($orderId);
        $order = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(`sales_channel_id`)) AS `sales_channel_id`, LOWER(HEX(oc.`customer_id`)) AS `customer_id`
             FROM `order` o LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             WHERE o.`id` = :id AND o.`version_id` = :live',
            ['id' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        if ($order === false) {
            return self::error('Order not found.', Response::HTTP_NOT_FOUND);
        }

        $connection = $this->resolver->forSalesChannel(self::toString($order['sales_channel_id']), $context);
        $states = array_map(ContactInsightReader::state(...), $this->states->findForEntities(SyncEntity::Order, [$orderId]));
        $links = [];
        if ($connection !== null) {
            foreach ($states as $state) {
                if ($state['remoteType'] === RemoteType::Deal->value && \is_string($state['remoteId'])) {
                    $links['deal'] = self::appUrl($connection->getApiUrl(), 'deals/' . $state['remoteId']);
                }
            }
            $customerId = $order['customer_id'];
            if (\is_string($customerId) && $customerId !== '') {
                $contact = $this->states->find(new SyncStateKey(SyncEntity::Customer, $customerId, $connection->getId(), RemoteType::Contact));
                if ($contact?->remoteId !== null) {
                    $links['contact'] = ContactInsightReader::contactUrl($connection->getApiUrl(), $contact->remoteId);
                }
            }
        }

        return new JsonResponse([
            'connection' => $connection === null ? null : ['id' => $connection->getId(), 'name' => $connection->getName(), 'status' => $connection->getStatus()->value],
            'states' => $states,
            'links' => array_filter($links),
        ]);
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/order/{orderId}/sync',
        name: 'api.action.mvx-active-campaign.order.sync',
        requirements: ['orderId' => '[0-9a-fA-F]{32}'],
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function syncOrder(string $orderId, Context $context): JsonResponse
    {
        return $this->syncNow(SyncEntity::Order, strtolower($orderId), 'order', $context);
    }

    private function syncNow(SyncEntity $entity, string $id, string $table, Context $context): JsonResponse
    {
        $salesChannelId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(`sales_channel_id`)) FROM `' . $table . '` WHERE `id` = :id' . ($entity === SyncEntity::Order ? ' AND `version_id` = :live' : ''),
            ['id' => Uuid::fromHexToBytes($id)] + ($entity === SyncEntity::Order ? ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)] : []),
        );
        if (!\is_string($salesChannelId)) {
            return self::error('Record not found.', Response::HTTP_NOT_FOUND);
        }
        $connection = $this->resolver->forSalesChannel($salesChannelId, $context);
        if ($connection === null) {
            return self::error('The sales channel has no usable ActiveCampaign connection.', Response::HTTP_CONFLICT);
        }

        $this->states->resetEntities($entity, [$id], $connection->getId());
        $outcome = $this->processor->process($entity, [$id], Lane::Live);
        if ($entity === SyncEntity::Customer) {
            $this->contacts->forget($connection->getId(), $id);
        }
        $this->logger->info('ActiveCampaign record sync requested from the administration', [
            'audit' => true,
            'category' => LogCategory::Admin->value,
            'code' => 'sync_now',
            'connectionId' => $connection->getId(),
            'entity' => $entity->value,
            'entityId' => $id,
        ]);

        return new JsonResponse(['queued' => $outcome->enqueued, 'outcome' => $outcome->toArray()]);
    }

    private static function appUrl(string $apiUrl, string $path): ?string
    {
        $contactUrl = ContactInsightReader::contactUrl($apiUrl, 0);

        return $contactUrl === null ? null : str_replace('/app/contacts/0', '/app/' . $path, $contactUrl);
    }

    private static function error(string $detail, int $status): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => (string) $status, 'detail' => $detail]]], $status);
    }

    private static function toString(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
