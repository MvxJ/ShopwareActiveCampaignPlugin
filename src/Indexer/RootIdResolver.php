<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Maps written child records to the root records the indexers sync, one query per child entity
 * and batch (live versions only). All ids are hex.
 */
final readonly class RootIdResolver
{
    private const CHUNK_SIZE = 1000;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Values of $column of the rows of $table with the given ids, e.g. the order ids of written
     * order deliveries. Table and column names are fixed by the indexers, never user input.
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    public function lookup(string $table, string $column, array $ids, ?string $versionColumn = null, string $idColumn = 'id'): array
    {
        $sql = \sprintf(
            'SELECT DISTINCT LOWER(HEX(`%s`)) FROM `%s` WHERE `%s` IN (:ids) AND `%s` IS NOT NULL',
            $column,
            $table,
            $idColumn,
            $column,
        );
        $parameters = [];
        if ($versionColumn !== null) {
            $sql .= \sprintf(' AND `%s` = :live', $versionColumn);
            $parameters['live'] = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        }

        return $this->fetchIds($sql, $ids, $parameters);
    }

    /**
     * Customers of the given orders (only orders of registered customers have one).
     *
     * @param list<string> $orderIds
     *
     * @return list<string>
     */
    public function customersOfOrders(array $orderIds): array
    {
        return $this->lookup('order_customer', 'customer_id', $orderIds, 'order_version_id', 'order_id');
    }

    /**
     * Variants of the given products: a change of a parent is inherited by its variants.
     *
     * @param list<string> $productIds
     *
     * @return list<string>
     */
    public function variantsOf(array $productIds): array
    {
        return $this->lookup('product', 'id', $productIds, 'version_id', 'parent_id');
    }

    /**
     * Custom object children removed together with deleted wishlists, customers or products (database
     * cascade; reviews of a deleted customer only lose the customer, their records go too).
     *
     * @param list<string> $wishlistIds
     * @param list<string> $customerIds
     * @param list<string> $productIds  live products including variants
     *
     * @return array<string, list<string>> ids keyed by sync entity value
     */
    public function cascadedChildren(array $wishlistIds, array $customerIds, array $productIds): array
    {
        $children = [];
        if ($wishlistIds !== [] || $customerIds !== [] || $productIds !== []) {
            $children[SyncEntity::WishlistProduct->value] = $this->strings($this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(wp.`id`)) FROM `customer_wishlist_product` wp
                 INNER JOIN `customer_wishlist` w ON w.`id` = wp.`customer_wishlist_id`
                 WHERE w.`id` IN (:wishlists) OR w.`customer_id` IN (:customers) OR wp.`product_id` IN (:products)',
                self::binaryLists(['wishlists' => $wishlistIds, 'customers' => $customerIds, 'products' => $productIds]),
                ['wishlists' => ArrayParameterType::BINARY, 'customers' => ArrayParameterType::BINARY, 'products' => ArrayParameterType::BINARY],
            ));
        }
        if ($customerIds !== [] || $productIds !== []) {
            $children[SyncEntity::ProductReview->value] = $this->strings($this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(`id`)) FROM `product_review` WHERE `customer_id` IN (:customers) OR `product_id` IN (:products)',
                self::binaryLists(['customers' => $customerIds, 'products' => $productIds]),
                ['customers' => ArrayParameterType::BINARY, 'products' => ArrayParameterType::BINARY],
            ));
        }

        return array_filter($children, static fn (array $ids): bool => $ids !== []);
    }

    /**
     * Binary id lists for IN (...); an empty list matches nothing (one impossible id).
     *
     * @param array<string, list<string>> $lists
     *
     * @return array<string, list<string>>
     */
    private static function binaryLists(array $lists): array
    {
        return array_map(static fn (array $ids): array => $ids === [] ? [str_repeat("\0", 16)] : array_values(Uuid::fromHexToBytesList($ids)), $lists);
    }

    /**
     * Newsletter recipients split into the registered customer with the same e-mail address in the
     * same sales channel (the contact belongs to the customer) and recipients without a customer.
     *
     * @param list<string> $recipientIds
     *
     * @return array{customers: list<string>, recipients: list<string>}
     */
    public function newsletterRecipients(array $recipientIds): array
    {
        $customers = [];
        $recipients = [];
        foreach (array_chunk($recipientIds, self::CHUNK_SIZE) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(nr.`id`)) AS `recipient`, LOWER(HEX(MIN(c.`id`))) AS `customer`
                 FROM `newsletter_recipient` nr
                 LEFT JOIN `customer` c ON c.`email` = nr.`email` AND c.`sales_channel_id` = nr.`sales_channel_id` AND c.`guest` = 0
                 WHERE nr.`id` IN (:ids)
                 GROUP BY nr.`id`',
                ['ids' => Uuid::fromHexToBytesList($chunk)],
                ['ids' => ArrayParameterType::BINARY],
            );
            foreach ($rows as $row) {
                if (\is_string($row['customer'] ?? null) && $row['customer'] !== '') {
                    $customers[] = $row['customer'];
                } elseif (\is_string($row['recipient'] ?? null)) {
                    $recipients[] = $row['recipient'];
                }
            }
        }

        return ['customers' => array_values(array_unique($customers)), 'recipients' => $recipients];
    }

    /**
     * Products of written SEO URLs of the product detail page.
     *
     * @param list<string> $seoUrlIds
     *
     * @return list<string>
     */
    public function productsOfSeoUrls(array $seoUrlIds): array
    {
        return $this->fetchIds(
            "SELECT DISTINCT LOWER(HEX(`foreign_key`)) FROM `seo_url` WHERE `id` IN (:ids) AND `route_name` = 'frontend.detail.page'",
            $seoUrlIds,
        );
    }

    /**
     * One page of the customers of the given customer groups (keyset, ordered by id).
     *
     * @param list<string> $groupIds
     *
     * @return list<string>
     */
    public function customersOfGroups(array $groupIds, ?string $afterId, int $limit): array
    {
        if ($groupIds === []) {
            return [];
        }

        $sql = 'SELECT LOWER(HEX(`id`)) FROM `customer` WHERE `customer_group_id` IN (:ids)';
        $parameters = ['ids' => Uuid::fromHexToBytesList($groupIds)];
        if ($afterId !== null) {
            $sql .= ' AND `id` > :after';
            $parameters['after'] = Uuid::fromHexToBytes($afterId);
        }

        return $this->strings($this->connection->fetchFirstColumn(
            $sql . ' ORDER BY `id` LIMIT ' . max(1, $limit),
            $parameters,
            ['ids' => ArrayParameterType::BINARY],
        ));
    }

    /**
     * @param list<string>         $ids
     * @param array<string, mixed> $parameters
     *
     * @return list<string>
     */
    private function fetchIds(string $sql, array $ids, array $parameters = []): array
    {
        $result = [];
        foreach (array_chunk(array_values(array_unique($ids)), self::CHUNK_SIZE) as $chunk) {
            $values = $this->connection->fetchFirstColumn(
                $sql,
                ['ids' => Uuid::fromHexToBytesList($chunk)] + $parameters,
                ['ids' => ArrayParameterType::BINARY],
            );
            array_push($result, ...$this->strings($values));
        }

        return array_values(array_unique($result));
    }

    /**
     * @param list<mixed> $values
     *
     * @return list<string>
     */
    private function strings(array $values): array
    {
        return array_values(array_filter($values, static fn (mixed $value): bool => \is_string($value) && $value !== ''));
    }
}
