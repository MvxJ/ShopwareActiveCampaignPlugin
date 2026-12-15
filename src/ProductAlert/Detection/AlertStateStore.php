<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Plain SQL access to activecampaign_product_alert_state (only products somebody waits for).
 */
final readonly class AlertStateStore
{
    public const TABLE = 'activecampaign_product_alert_state';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function find(string $productId, string $salesChannelId, string $currencyId): ?AlertState
    {
        $row = $this->connection->fetchAssociative(
            'SELECT `available`, `reference_price`, `last_price`, `available_since`, `last_back_in_stock_at` FROM `' . self::TABLE . '`
             WHERE `product_id` = ? AND `sales_channel_id` = ? AND `currency_id` = ?',
            [Uuid::fromHexToBytes($productId), Uuid::fromHexToBytes($salesChannelId), Uuid::fromHexToBytes($currencyId)],
        );
        if ($row === false) {
            return null;
        }
        $date = static fn (mixed $value): ?\DateTimeImmutable => \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
        $price = static fn (mixed $value): ?float => is_numeric($value) ? (float) $value : null;

        return new AlertState(
            $productId,
            $salesChannelId,
            $currencyId,
            (bool) $row['available'],
            $price($row['reference_price']),
            $price($row['last_price']),
            $date($row['available_since']),
            $date($row['last_back_in_stock_at']),
        );
    }

    public function save(AlertState $state, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `' . self::TABLE . '` (`product_id`, `sales_channel_id`, `currency_id`, `available`, `reference_price`, `last_price`, `available_since`, `last_back_in_stock_at`, `updated_at`)
             VALUES (:product, :channel, :currency, :available, :reference, :last, :since, :notified, :now)
             ON DUPLICATE KEY UPDATE `available` = VALUES(`available`), `reference_price` = VALUES(`reference_price`), `last_price` = VALUES(`last_price`),
                `available_since` = VALUES(`available_since`), `updated_at` = VALUES(`updated_at`)',
            [
                'product' => Uuid::fromHexToBytes($state->productId),
                'channel' => Uuid::fromHexToBytes($state->salesChannelId),
                'currency' => Uuid::fromHexToBytes($state->currencyId),
                'available' => $state->available ? 1 : 0,
                'reference' => $state->referencePrice,
                'last' => $state->lastPrice,
                'since' => $state->availableSince === null ? null : ProductAlertStore::date($state->availableSince),
                'notified' => $state->lastBackInStockAt === null ? null : ProductAlertStore::date($state->lastBackInStockAt),
                'now' => ProductAlertStore::date($now),
            ],
        );
    }

    /**
     * Stores the state as the baseline unless the product already has one (subscribe request).
     */
    public function saveBaseline(AlertState $state, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'INSERT IGNORE INTO `' . self::TABLE . '` (`product_id`, `sales_channel_id`, `currency_id`, `available`, `reference_price`, `last_price`, `available_since`, `updated_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                Uuid::fromHexToBytes($state->productId),
                Uuid::fromHexToBytes($state->salesChannelId),
                Uuid::fromHexToBytes($state->currencyId),
                $state->available ? 1 : 0,
                $state->referencePrice,
                $state->lastPrice,
                $state->availableSince === null ? null : ProductAlertStore::date($state->availableSince),
                ProductAlertStore::date($now),
            ],
        );
    }

    /**
     * Marks the back in stock report of an availability that started at $availableSince: true for
     * exactly one caller, and only after the cooldown since the last report.
     */
    public function claimBackInStock(string $productId, string $salesChannelId, string $currencyId, \DateTimeImmutable $availableSince, \DateTimeImmutable $cooldownCutoff, \DateTimeImmutable $now): bool
    {
        return $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `last_back_in_stock_at` = :now, `updated_at` = :now
             WHERE `product_id` = :product AND `sales_channel_id` = :channel AND `currency_id` = :currency AND `available` = 1
                AND `available_since` = :since AND (`last_back_in_stock_at` IS NULL OR `last_back_in_stock_at` <= :cutoff)',
            [
                'now' => ProductAlertStore::date($now),
                'product' => Uuid::fromHexToBytes($productId),
                'channel' => Uuid::fromHexToBytes($salesChannelId),
                'currency' => Uuid::fromHexToBytes($currencyId),
                'since' => ProductAlertStore::date($availableSince),
                'cutoff' => ProductAlertStore::date($cooldownCutoff),
            ],
        ) > 0;
    }

    /**
     * Products of the list that have a state row.
     *
     * @param list<string> $productIds
     *
     * @return list<string>
     */
    public function knownProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return array_values(array_map(RowValue::string(...), $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(`product_id`)) FROM `' . self::TABLE . '` WHERE `product_id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($productIds)],
            ['ids' => ArrayParameterType::BINARY],
        )));
    }
}
