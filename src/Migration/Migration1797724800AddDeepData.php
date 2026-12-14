<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * DeepData e-commerce: order and abandoned cart options of a connection, the start of the live
 * DeepData sync (older orders are historical) and the captured carts.
 *
 * Connections that already have a DeepData connection start their live sync now, so that a later
 * import of their older orders runs no automations.
 */
final class Migration1797724800AddDeepData extends MigrationStep
{
    private const COLUMNS = [
        'deep_data_since' => 'ADD COLUMN `deep_data_since` DATETIME(3) NULL AFTER `deep_data_connection_id`',
        'ecom_cancelled_mode' => "ADD COLUMN `ecom_cancelled_mode` VARCHAR(16) NOT NULL DEFAULT 'zero' AFTER `contact_delete_mode`",
        'ecom_import_months' => 'ADD COLUMN `ecom_import_months` INT UNSIGNED NOT NULL DEFAULT 24 AFTER `ecom_cancelled_mode`',
        'abandoned_cart_delay_minutes' => 'ADD COLUMN `abandoned_cart_delay_minutes` INT UNSIGNED NOT NULL DEFAULT 60 AFTER `ecom_import_months`',
        'abandoned_cart_max_age_days' => 'ADD COLUMN `abandoned_cart_max_age_days` INT UNSIGNED NOT NULL DEFAULT 7 AFTER `abandoned_cart_delay_minutes`',
        'abandoned_cart_link_days' => 'ADD COLUMN `abandoned_cart_link_days` INT UNSIGNED NOT NULL DEFAULT 30 AFTER `abandoned_cart_max_age_days`',
        'abandoned_cart_consent' => "ADD COLUMN `abandoned_cart_consent` VARCHAR(16) NOT NULL DEFAULT 'newsletter' AFTER `abandoned_cart_link_days`",
    ];

    public function getCreationTimestamp(): int
    {
        return 1797724800;
    }

    public function update(Connection $connection): void
    {
        foreach (self::COLUMNS as $column => $sql) {
            $exists = $connection->fetchOne(
                'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
                ['activecampaign_connection', $column],
            );
            if ($exists === false) {
                $connection->executeStatement('ALTER TABLE `activecampaign_connection` ' . $sql);
            }
        }

        $connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `deep_data_since` = ? WHERE `deep_data_connection_id` IS NOT NULL AND `deep_data_since` IS NULL',
            [(new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT)],
        );

        // `active_token` is the context token while the cart can still change (open, queued,
        // abandoned): one such row per token. Converted and expired rows keep their history.
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_cart` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NOT NULL,
                `sales_channel_domain_id` BINARY(16) NULL,
                `language_id` BINARY(16) NOT NULL,
                `currency_id` BINARY(16) NOT NULL,
                `customer_id` BINARY(16) NOT NULL,
                `context_token` VARCHAR(255) NOT NULL,
                `snapshot` JSON NOT NULL,
                `snapshot_hash` CHAR(64) NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `active_token` VARCHAR(255) GENERATED ALWAYS AS (IF(`status` IN ('open', 'queued', 'abandoned'), `context_token`, NULL)) STORED,
                `remote_id` VARCHAR(64) NULL,
                `order_id` BINARY(16) NULL,
                `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
                `last_error` VARCHAR(1024) NULL,
                `last_change_at` DATETIME(3) NOT NULL,
                `abandoned_at` DATETIME(3) NULL,
                `sent_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_cart.active_token` (`active_token`),
                KEY `idx.activecampaign_cart.status_change` (`status`, `last_change_at`),
                KEY `idx.activecampaign_cart.order_id` (`order_id`),
                CONSTRAINT `json.activecampaign_cart.snapshot` CHECK (JSON_VALID(`snapshot`)),
                CONSTRAINT `fk.activecampaign_cart.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_cart.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_cart.customer_id` FOREIGN KEY (`customer_id`)
                    REFERENCES `customer` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
