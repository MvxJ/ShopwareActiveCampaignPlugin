<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Reconcile;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItem;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItemStore;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Shopware records of a connection's sales channels, looked up in batches for the reconciliation
 * (plain SQL, read only). E-mail addresses are compared normalised (trimmed, lower case).
 */
final readonly class ShopRecords
{
    /** Newsletter recipient states that count as subscribed. */
    public const SUBSCRIBED = ['direct', 'optIn'];

    public function __construct(
        private Connection $connection,
    ) {
    }

    public static function normalise(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * @return list<string> sales channel ids (bytes)
     */
    public function channels(string $connectionId): array
    {
        return array_values(array_filter($this->connection->fetchFirstColumn(
            'SELECT `sales_channel_id` FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = :id',
            ['id' => Uuid::fromHexToBytes($connectionId)],
        ), 'is_string'));
    }

    /**
     * @param list<string> $emails normalised
     *
     * @return array<string, list<array{id: string, guest: bool}>> e-mail => customers
     */
    public function customersByEmail(string $connectionId, array $emails): array
    {
        $channels = $this->channels($connectionId);
        if ($emails === [] || $channels === []) {
            return [];
        }
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(TRIM(`email`)) AS `email`, LOWER(HEX(`id`)) AS `id`, `guest` FROM `customer`
             WHERE LOWER(TRIM(`email`)) IN (:emails) AND `sales_channel_id` IN (:channels) ORDER BY `created_at`, `id`',
            ['emails' => $emails, 'channels' => $channels],
            ['emails' => ArrayParameterType::STRING, 'channels' => ArrayParameterType::BINARY],
        ) as $row) {
            $result[RowValue::string($row['email'])][] = ['id' => RowValue::string($row['id']), 'guest' => (bool) $row['guest']];
        }

        return $result;
    }

    /**
     * @param list<string> $emails normalised
     *
     * @return array<string, list<array{id: string, subscribed: bool}>> e-mail => newsletter recipients
     */
    public function recipientsByEmail(string $connectionId, array $emails): array
    {
        $channels = $this->channels($connectionId);
        if ($emails === [] || $channels === []) {
            return [];
        }
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(TRIM(`email`)) AS `email`, LOWER(HEX(`id`)) AS `id`, `status` FROM `newsletter_recipient`
             WHERE LOWER(TRIM(`email`)) IN (:emails) AND `sales_channel_id` IN (:channels) ORDER BY `created_at`, `id`',
            ['emails' => $emails, 'channels' => $channels],
            ['emails' => ArrayParameterType::STRING, 'channels' => ArrayParameterType::BINARY],
        ) as $row) {
            $result[RowValue::string($row['email'])][] = ['id' => RowValue::string($row['id']), 'subscribed' => \in_array($row['status'], self::SUBSCRIBED, true)];
        }

        return $result;
    }

    /**
     * Orders of the connection's sales channels whose id or order number is one of the keys.
     *
     * @param list<string> $keys external ids and order numbers
     *
     * @return list<array{id: string, orderNumber: string, email: string}>
     */
    public function ordersByKeys(string $connectionId, array $keys): array
    {
        $channels = $this->channels($connectionId);
        $keys = array_values(array_unique(array_filter($keys, static fn (string $key): bool => $key !== '')));
        if ($keys === [] || $channels === []) {
            return [];
        }
        $ids = [];
        foreach ($keys as $key) {
            $hex = strtolower(str_replace('-', '', $key));
            if (Uuid::isValid($hex)) {
                $ids[] = Uuid::fromHexToBytes($hex);
            }
        }

        $parameters = ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'channels' => $channels, 'numbers' => $keys];
        $types = ['channels' => ArrayParameterType::BINARY, 'numbers' => ArrayParameterType::STRING];
        if ($ids !== []) {
            $parameters['ids'] = $ids;
            $types['ids'] = ArrayParameterType::BINARY;
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.`id`)) AS `id`, o.`order_number`, LOWER(TRIM(COALESCE(oc.`email`, \'\'))) AS `email`
             FROM `order` o
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             WHERE o.`version_id` = :live AND o.`sales_channel_id` IN (:channels)
               AND (o.`order_number` IN (:numbers)' . ($ids === [] ? '' : ' OR o.`id` IN (:ids)') . ')',
            $parameters,
            $types,
        );

        return array_map(static fn (array $row): array => [
            'id' => RowValue::string($row['id']),
            'orderNumber' => \is_string($row['order_number']) ? $row['order_number'] : '',
            'email' => \is_string($row['email']) ? $row['email'] : '',
        ], $rows);
    }

    /**
     * Distinct addresses of customers (guests with $guests) and newsletter recipients of the
     * connection that the report does not list as contacts: they are created by the next sync.
     */
    public function countNewContacts(string $connectionId, string $runId, bool $guests): int
    {
        $channels = $this->channels($connectionId);
        if ($channels === []) {
            return 0;
        }
        $count = $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT x.`email`) FROM (
                SELECT LOWER(TRIM(`email`)) AS `email` FROM `customer` WHERE `sales_channel_id` IN (:channels) AND (`guest` = 0 OR :guests = 1)
                UNION ALL SELECT LOWER(TRIM(`email`)) FROM `newsletter_recipient` WHERE `sales_channel_id` IN (:channels)
             ) x
             WHERE x.`email` <> \'\' AND NOT EXISTS (
                SELECT 1 FROM `' . MigrationItemStore::TABLE . '` i WHERE i.`run_id` = :runId AND i.`kind` = :kind AND i.`email` = x.`email`
             )',
            ['channels' => $channels, 'guests' => $guests ? 1 : 0, 'runId' => Uuid::fromHexToBytes($runId), 'kind' => MigrationItem::KIND_CONTACT],
            ['channels' => ArrayParameterType::BINARY],
        );

        return is_numeric($count) ? (int) $count : 0;
    }

    /**
     * Orders of the connection that the report does not list: they are created by the next sync.
     */
    public function countNewOrders(string $connectionId, string $runId): int
    {
        $channels = $this->channels($connectionId);
        if ($channels === []) {
            return 0;
        }
        $count = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM `order` o
             WHERE o.`version_id` = :live AND o.`sales_channel_id` IN (:channels) AND NOT EXISTS (
                SELECT 1 FROM `' . MigrationItemStore::TABLE . '` i
                WHERE i.`run_id` = :runId AND i.`kind` = :kind AND i.`shopware_entity_id` = o.`id`
             )',
            ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'channels' => $channels, 'runId' => Uuid::fromHexToBytes($runId), 'kind' => MigrationItem::KIND_ORDER],
            ['channels' => ArrayParameterType::BINARY],
        );

        return is_numeric($count) ? (int) $count : 0;
    }
}
