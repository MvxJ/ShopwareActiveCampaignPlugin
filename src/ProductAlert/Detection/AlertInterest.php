<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertStatus;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * The products somebody waits for, per sales channel: open alerts, known states and (when a
 * connection notifies wishlists) wishlist entries. One query per batch, so stock and price changes
 * of other products cost nothing more.
 */
final readonly class AlertInterest
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param list<string> $productIds
     *
     * @return list<array{productId: string, salesChannelId: string, wishlist: bool}>
     */
    public function pairs(array $productIds, bool $withWishlists): array
    {
        $productIds = array_values(array_unique(array_filter(array_map(strtolower(...), $productIds), Uuid::isValid(...))));
        if ($productIds === []) {
            return [];
        }
        $sql = 'SELECT LOWER(HEX(`product_id`)) AS `product`, LOWER(HEX(`sales_channel_id`)) AS `channel`, 0 AS `wishlist` FROM `' . ProductAlertStore::TABLE . '`
                WHERE `product_id` IN (:ids) AND `status` IN (:open)
            UNION SELECT LOWER(HEX(`product_id`)), LOWER(HEX(`sales_channel_id`)), 0 FROM `' . AlertStateStore::TABLE . '` WHERE `product_id` IN (:ids)';
        if ($withWishlists) {
            $sql .= ' UNION SELECT LOWER(HEX(wp.`product_id`)), LOWER(HEX(w.`sales_channel_id`)), 1 FROM `customer_wishlist_product` wp
                INNER JOIN `customer_wishlist` w ON w.`id` = wp.`customer_wishlist_id` WHERE wp.`product_id` IN (:ids)';
        }

        $pairs = [];
        foreach (array_chunk($productIds, 500) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                $sql,
                ['ids' => Uuid::fromHexToBytesList($chunk), 'open' => [AlertStatus::Pending->value, AlertStatus::Active->value]],
                ['ids' => ArrayParameterType::BINARY, 'open' => ArrayParameterType::STRING],
            );
            foreach ($rows as $row) {
                $key = RowValue::string($row['product']) . '|' . RowValue::string($row['channel']);
                $pairs[$key] = [
                    'productId' => RowValue::string($row['product']),
                    'salesChannelId' => RowValue::string($row['channel']),
                    'wishlist' => ($pairs[$key]['wishlist'] ?? false) || (bool) $row['wishlist'],
                ];
            }
        }

        return array_values($pairs);
    }
}
