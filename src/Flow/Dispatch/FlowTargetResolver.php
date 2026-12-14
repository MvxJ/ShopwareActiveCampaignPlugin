<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Dispatch;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Flow\Aware\ActiveCampaignContactAware;
use Shopware\Core\Content\Flow\Dispatching\StorableFlow;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Event\CustomerAware;
use Shopware\Core\Framework\Event\OrderAware;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Finds the target of a flow action from the ids in the flow store (never the lazy loaded data):
 * the order's customer (guests included), else the customer. One query each.
 */
final readonly class FlowTargetResolver
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function resolve(StorableFlow $flow): ?FlowTarget
    {
        $orderId = $flow->getStore(OrderAware::ORDER_ID);
        $customerId = $flow->getStore(CustomerAware::CUSTOMER_ID);
        $row = false;

        if (\is_string($orderId) && Uuid::isValid($orderId)) {
            $row = $this->connection->fetchAssociative(
                'SELECT oc.`email`, LOWER(HEX(o.`sales_channel_id`)) AS `channel` FROM `order` o
                 INNER JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
                 WHERE o.`id` = :id AND o.`version_id` = :version',
                ['id' => Uuid::fromHexToBytes($orderId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            );
        }
        if ($row === false && \is_string($customerId) && Uuid::isValid($customerId)) {
            $row = $this->connection->fetchAssociative(
                'SELECT `email`, LOWER(HEX(`sales_channel_id`)) AS `channel` FROM `customer` WHERE `id` = :id',
                ['id' => Uuid::fromHexToBytes($customerId)],
            );
        }
        if ($row === false || !\is_string($row['email']) || trim($row['email']) === '' || !\is_string($row['channel'])) {
            return null;
        }

        $contactId = $flow->getStore(ActiveCampaignContactAware::CONTACT_ID);
        $connectionId = $flow->getStore(ActiveCampaignContactAware::CONNECTION_ID);

        return new FlowTarget(
            mb_strtolower(trim($row['email'])),
            $row['channel'],
            is_numeric($contactId) && (int) $contactId > 0 ? (int) $contactId : null,
            \is_string($connectionId) && Uuid::isValid($connectionId) ? strtolower($connectionId) : null,
        );
    }
}
