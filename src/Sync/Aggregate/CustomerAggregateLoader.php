<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Aggregate;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Checkout\Order\OrderStates;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Order statistics of customers for payload builders: two queries per batch. Not core's
 * customer.order_count, which counts orders of all sales channels: only orders of the given sales
 * channels (those of the connection) count, in the live version and not cancelled. Amounts are
 * converted to the default currency (amount / currency factor) and rounded to cents per order.
 * Favourite category: the category with the highest ordered quantity (variants count for the
 * categories they inherit), on a tie the one ordered last.
 */
final readonly class CustomerAggregateLoader
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param list<string> $customerIds
     * @param list<string> $salesChannelIds
     *
     * @return array<string, CustomerAggregates> keyed by customer id; customers without orders get empty aggregates
     */
    public function load(array $customerIds, array $salesChannelIds): array
    {
        $customerIds = array_values(array_unique(array_map('strtolower', $customerIds)));
        $aggregates = array_fill_keys($customerIds, new CustomerAggregates());
        if ($customerIds === [] || $salesChannelIds === []) {
            return $aggregates;
        }

        $parameters = [
            'customers' => Uuid::fromHexToBytesList($customerIds),
            'channels' => Uuid::fromHexToBytesList(array_values(array_unique($salesChannelIds))),
            'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            'cancelled' => OrderStates::STATE_CANCELLED,
            'language' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
        ];
        $types = ['customers' => ArrayParameterType::BINARY, 'channels' => ArrayParameterType::BINARY];
        $orders = <<<'SQL'
            FROM `order_customer` oc
            INNER JOIN `order` o ON o.`id` = oc.`order_id` AND o.`version_id` = oc.`order_version_id`
            INNER JOIN `state_machine_state` s ON s.`id` = o.`state_id`
            WHERE oc.`customer_id` IN (:customers) AND oc.`version_id` = :live
              AND o.`sales_channel_id` IN (:channels) AND s.`technical_name` <> :cancelled
            SQL;

        $totals = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(oc.`customer_id`)) AS `customer`, COUNT(*) AS `orders`,
                    SUM(ROUND(o.`amount_total` / IF(o.`currency_factor` > 0, o.`currency_factor`, 1) * 100)) AS `total`,
                    MAX(o.`order_date_time`) AS `last`
             ' . $orders . '
             GROUP BY oc.`customer_id`',
            $parameters,
            $types,
        );

        $categories = $this->favouriteCategories($orders, $parameters, $types);

        foreach ($totals as $row) {
            if (!\is_string($row['customer'])) {
                continue;
            }
            $customerId = $row['customer'];
            $count = is_numeric($row['orders']) ? (int) $row['orders'] : 0;
            $total = is_numeric($row['total']) ? (int) $row['total'] : 0;
            $last = \is_string($row['last']) ? new \DateTimeImmutable($row['last'], new \DateTimeZone('UTC')) : null;
            $aggregates[$customerId] = new CustomerAggregates(
                $count,
                $total,
                $count > 0 ? (int) round($total / $count) : 0,
                $last,
                $categories[$customerId]['id'] ?? null,
                $categories[$customerId]['name'] ?? null,
            );
        }

        return $aggregates;
    }

    /**
     * @param array<string, mixed>                     $parameters
     * @param array<string, ArrayParameterType> $types
     *
     * @return array<string, array{id: string, name: string|null}>
     */
    private function favouriteCategories(string $orders, array $parameters, array $types): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(oc.`customer_id`)) AS `customer`, LOWER(HEX(pc.`category_id`)) AS `category`,
                    MAX(ct.`name`) AS `name`, SUM(li.`quantity`) AS `quantity`, MAX(o.`order_date_time`) AS `last`
             ' . str_replace('WHERE', '
            INNER JOIN `order_line_item` li ON li.`order_id` = o.`id` AND li.`order_version_id` = o.`version_id` AND li.`product_id` IS NOT NULL
            INNER JOIN `product` p ON p.`id` = li.`product_id` AND p.`version_id` = :live
            INNER JOIN `product_category` pc ON pc.`product_id` = COALESCE(p.`categories`, p.`id`) AND pc.`product_version_id` = :live
            LEFT JOIN `category_translation` ct ON ct.`category_id` = pc.`category_id` AND ct.`category_version_id` = pc.`category_version_id`
                AND ct.`language_id` = :language
            WHERE', $orders) . '
             GROUP BY oc.`customer_id`, pc.`category_id`
             ORDER BY `quantity` DESC, `last` DESC, `category`',
            $parameters,
            $types,
        );

        $favourites = [];
        foreach ($rows as $row) {
            $customerId = $row['customer'];
            if (\is_string($customerId) && !isset($favourites[$customerId]) && \is_string($row['category'])) {
                $favourites[$customerId] = ['id' => $row['category'], 'name' => \is_string($row['name']) ? $row['name'] : null];
            }
        }

        return $favourites;
    }
}
