<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\Order;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Order id and sales channel of an order, order transaction or order delivery (live version), one
 * query.
 */
final readonly class OrderReferenceResolver
{
    public const ORDER = 'order';
    public const TRANSACTION = 'order_transaction';
    public const DELIVERY = 'order_delivery';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return array{orderId: string, salesChannelId: string}|null
     */
    public function resolve(string $entityName, string $entityId): ?array
    {
        $sql = match ($entityName) {
            self::ORDER => 'SELECT LOWER(HEX(o.`id`)) AS `orderId`, LOWER(HEX(o.`sales_channel_id`)) AS `salesChannelId`
                FROM `order` o WHERE o.`id` = :id AND o.`version_id` = :live',
            self::TRANSACTION, self::DELIVERY => 'SELECT LOWER(HEX(o.`id`)) AS `orderId`, LOWER(HEX(o.`sales_channel_id`)) AS `salesChannelId`
                FROM `' . $entityName . '` child
                INNER JOIN `order` o ON o.`id` = child.`order_id` AND o.`version_id` = child.`order_version_id`
                WHERE child.`id` = :id AND child.`version_id` = :live',
            default => null,
        };
        if ($sql === null || !Uuid::isValid($entityId)) {
            return null;
        }

        $row = $this->connection->fetchAssociative($sql, [
            'id' => Uuid::fromHexToBytes($entityId),
            'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
        ]);
        if ($row === false || !\is_string($row['orderId'] ?? null) || !\is_string($row['salesChannelId'] ?? null)) {
            return null;
        }

        return ['orderId' => $row['orderId'], 'salesChannelId' => $row['salesChannelId']];
    }
}
