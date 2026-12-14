<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Plain SQL access to activecampaign_cart. Every cart write of a storefront request is one
 * statement; nothing here calls ActiveCampaign.
 *
 * One row per context token is "active" (open, queued or abandoned; unique key on the generated
 * column `active_token`). A converted or expired row is history: the next cart of the same token
 * is a new row with a new id (= externalcheckoutid), so an order placed later can never overwrite
 * an earlier one.
 */
final readonly class CartStore
{
    public const TABLE = 'activecampaign_cart';

    public const KEEP_DAYS = 30;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Inserts the open cart of the token or updates its active row. A changed snapshot opens the
     * row again (an abandoned cart is sent again with the new content and date).
     *
     * @param array<string, mixed> $snapshot
     */
    public function capture(
        string $connectionId,
        string $salesChannelId,
        ?string $domainId,
        string $languageId,
        string $currencyId,
        string $customerId,
        string $token,
        array $snapshot,
        \DateTimeImmutable $now,
    ): void {
        $json = json_encode($snapshot, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
        $this->connection->executeStatement(
            'INSERT INTO `' . self::TABLE . '` (`id`, `connection_id`, `sales_channel_id`, `sales_channel_domain_id`, `language_id`, `currency_id`,
                `customer_id`, `context_token`, `snapshot`, `snapshot_hash`, `status`, `last_change_at`, `created_at`)
             VALUES (:id, :connection, :channel, :domain, :language, :currency, :customer, :token, :snapshot, :hash, :open, :now, :now)
             ON DUPLICATE KEY UPDATE
                `status` = IF(`snapshot_hash` = VALUES(`snapshot_hash`), `status`, :open),
                `last_change_at` = IF(`snapshot_hash` = VALUES(`snapshot_hash`), `last_change_at`, VALUES(`last_change_at`)),
                `attempts` = IF(`snapshot_hash` = VALUES(`snapshot_hash`), `attempts`, 0),
                `snapshot` = VALUES(`snapshot`),
                `snapshot_hash` = VALUES(`snapshot_hash`),
                `connection_id` = VALUES(`connection_id`),
                `sales_channel_id` = VALUES(`sales_channel_id`),
                `sales_channel_domain_id` = VALUES(`sales_channel_domain_id`),
                `language_id` = VALUES(`language_id`),
                `currency_id` = VALUES(`currency_id`),
                `customer_id` = VALUES(`customer_id`),
                `updated_at` = VALUES(`created_at`)',
            [
                'id' => Uuid::randomBytes(),
                'connection' => Uuid::fromHexToBytes($connectionId),
                'channel' => Uuid::fromHexToBytes($salesChannelId),
                'domain' => $domainId === null ? null : Uuid::fromHexToBytes($domainId),
                'language' => Uuid::fromHexToBytes($languageId),
                'currency' => Uuid::fromHexToBytes($currencyId),
                'customer' => Uuid::fromHexToBytes($customerId),
                'token' => $token,
                'snapshot' => $json,
                'hash' => hash('sha256', $json),
                'open' => CartStatus::Open->value,
                'now' => self::date($now),
            ],
        );
    }

    /**
     * Expires the active cart of a token (emptied). Returns the expired cart when it was sent, so
     * that its remote cart can be deleted.
     */
    public function expireToken(string $token, \DateTimeImmutable $now): ?CartRecord
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM `' . self::TABLE . '` WHERE `active_token` = :token', ['token' => $token]);
        if ($row === false) {
            return null;
        }
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :expired, `updated_at` = :now WHERE `id` = :id',
            ['expired' => CartStatus::Expired->value, 'now' => self::date($now), 'id' => $row['id']],
        );
        $record = CartRecord::fromRow($row);

        return $record->remoteId === null ? null : $record;
    }

    /**
     * The order converted from the active cart of the token: the cart becomes history.
     */
    public function convert(string $token, string $orderId, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :converted, `order_id` = :order, `updated_at` = :now WHERE `active_token` = :token',
            ['converted' => CartStatus::Converted->value, 'order' => Uuid::fromHexToBytes($orderId), 'now' => self::date($now), 'token' => $token],
        );
    }

    /**
     * The cart sent to ActiveCampaign that became the order (its remote cart is converted).
     */
    public function sentCartOfOrder(string $orderId, string $connectionId): ?CartRecord
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM `' . self::TABLE . '` WHERE `order_id` = :order AND `connection_id` = :connection AND `remote_id` IS NOT NULL
             ORDER BY `created_at` DESC LIMIT 1',
            ['order' => Uuid::fromHexToBytes($orderId), 'connection' => Uuid::fromHexToBytes($connectionId)],
        );

        return $row === false ? null : CartRecord::fromRow($row);
    }

    public function find(string $id): ?CartRecord
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM `' . self::TABLE . '` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)]);

        return $row === false ? null : CartRecord::fromRow($row);
    }

    /**
     * Open carts whose last change is older than the connection's delay and younger than its
     * maximum age, of active connections; keyset pages by id.
     *
     * @return list<array{id: string, connectionId: string}>
     */
    public function findDue(\DateTimeImmutable $now, ?string $afterId, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(c.`id`)) AS `id`, LOWER(HEX(c.`connection_id`)) AS `connectionId`
             FROM `' . self::TABLE . '` c JOIN `activecampaign_connection` ac ON ac.`id` = c.`connection_id` AND ac.`active` = 1
             WHERE c.`status` = :open AND c.`order_id` IS NULL
               AND c.`last_change_at` <= DATE_SUB(:now, INTERVAL ac.`abandoned_cart_delay_minutes` MINUTE)
               AND c.`last_change_at` > DATE_SUB(:now, INTERVAL ac.`abandoned_cart_max_age_days` DAY)
               AND c.`id` > :after
             ORDER BY c.`id` LIMIT ' . $limit,
            ['open' => CartStatus::Open->value, 'now' => self::date($now), 'after' => $afterId === null ? str_repeat("\0", 16) : Uuid::fromHexToBytes($afterId)],
        );

        /* @phpstan-ignore return.type (selected as strings) */
        return $rows;
    }

    /**
     * @param list<string> $ids
     */
    public function markQueued(array $ids, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :queued, `updated_at` = :now WHERE `id` IN (:ids) AND `status` = :open',
            ['queued' => CartStatus::Queued->value, 'open' => CartStatus::Open->value, 'now' => self::date($now), 'ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY],
        );
    }

    /**
     * Sent: the remote cart id is kept even when the cart changed or was converted meanwhile (the
     * order writer then converts it).
     */
    public function markSent(string $id, string $remoteId, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `remote_id` = :remote, `status` = IF(`status` = :queued, :abandoned, `status`),
                `abandoned_at` = `last_change_at`, `sent_at` = :now, `attempts` = 0, `last_error` = NULL, `updated_at` = :now
             WHERE `id` = :id',
            [
                'remote' => $remoteId,
                'queued' => CartStatus::Queued->value,
                'abandoned' => CartStatus::Abandoned->value,
                'now' => self::date($now),
                'id' => Uuid::fromHexToBytes($id),
            ],
        );
    }

    /**
     * A failed send: back to open (the next scan retries) or, when given up, expired.
     */
    public function markFailed(string $id, string $error, bool $giveUp, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `attempts` = `attempts` + 1, `last_error` = :error,
                `status` = IF(`status` <> :queued, `status`, IF(:giveUp, :expired, :open)), `updated_at` = :now
             WHERE `id` = :id',
            [
                'error' => mb_substr($error, 0, 1024),
                'queued' => CartStatus::Queued->value,
                'giveUp' => (int) $giveUp,
                'expired' => CartStatus::Expired->value,
                'open' => CartStatus::Open->value,
                'now' => self::date($now),
                'id' => Uuid::fromHexToBytes($id),
            ],
        );
    }

    /**
     * Housekeeping of the scan: expires open carts older than the maximum age, reopens queued carts
     * whose message was lost and carts whose order was never written (failed checkout), and removes
     * history rows after $keepDays (privacy setting cartHistoryDays).
     */
    public function housekeeping(\DateTimeImmutable $now, int $keepDays = self::KEEP_DAYS): void
    {
        $params = [
            'now' => self::date($now),
            'hourAgo' => self::date($now->modify('-1 hour')),
            'dayAgo' => self::date($now->modify('-1 day')),
            'keep' => self::date($now->modify('-' . max(1, $keepDays) . ' days')),
            'open' => CartStatus::Open->value,
            'queued' => CartStatus::Queued->value,
            'abandoned' => CartStatus::Abandoned->value,
            'converted' => CartStatus::Converted->value,
            'expired' => CartStatus::Expired->value,
        ];
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` c JOIN `activecampaign_connection` ac ON ac.`id` = c.`connection_id`
             SET c.`status` = :expired, c.`last_error` = \'max_age\', c.`updated_at` = :now
             WHERE c.`status` = :open AND c.`last_change_at` <= DATE_SUB(:now, INTERVAL ac.`abandoned_cart_max_age_days` DAY)',
            $params,
        );
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :open, `updated_at` = :now WHERE `status` = :queued AND `updated_at` < :hourAgo',
            $params,
        );
        $lostConversion = '`status` = :converted AND `updated_at` < :hourAgo AND `updated_at` > :dayAgo
            AND NOT EXISTS (SELECT 1 FROM `order` o WHERE o.`id` = `' . self::TABLE . '`.`order_id`)';
        // IGNORE: a newer active cart of the token keeps the token
        $this->connection->executeStatement(
            'UPDATE IGNORE `' . self::TABLE . '` SET `status` = :open, `order_id` = NULL, `updated_at` = :now WHERE ' . $lostConversion,
            $params,
        );
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :expired, `updated_at` = :now WHERE ' . $lostConversion,
            $params,
        );
        $this->connection->executeStatement(
            'DELETE c FROM `' . self::TABLE . '` c JOIN `activecampaign_connection` ac ON ac.`id` = c.`connection_id`
             WHERE (c.`status` IN (:converted, :expired) AND c.`last_change_at` < :keep)
                OR (c.`status` = :abandoned AND c.`last_change_at` < DATE_SUB(:now, INTERVAL GREATEST(ac.`abandoned_cart_link_days`, ' . max(1, $keepDays) . ') DAY))',
            $params,
        );
    }

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
