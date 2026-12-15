<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * SMS and WhatsApp consents:
 *
 *  - activecampaign_channel_consent: one row per sales channel, address and channel (sms, whatsapp)
 *    with the current status and its proof (time, source, consent text and its hash, phone, keyed IP
 *    hash); `history` keeps the earlier grants and withdrawals. Consent is the shop's legal fact, so
 *    it belongs to the sales channel, not to a connection. The row survives a deleted customer
 *    (customer_id SET NULL) and is only removed by an erasure;
 *  - the connection's settings column (channel_consent_settings).
 */
final class Migration1799280000AddChannelConsents extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1799280000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_channel_consent` (
                `id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NOT NULL,
                `email` VARCHAR(255) NOT NULL,
                `customer_id` BINARY(16) NULL,
                `channel` VARCHAR(16) NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `phone` VARCHAR(32) NULL,
                `source` VARCHAR(32) NOT NULL,
                `consent_text` VARCHAR(1024) NULL,
                `text_version` VARCHAR(64) NULL,
                `ip_hash` VARCHAR(64) NULL,
                `granted_at` DATETIME(3) NULL,
                `withdrawn_at` DATETIME(3) NULL,
                `history` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_channel_consent.address_channel` (`sales_channel_id`, `email`, `channel`),
                KEY `idx.activecampaign_channel_consent.email` (`email`),
                CONSTRAINT `fk.activecampaign_channel_consent.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_channel_consent.customer_id` FOREIGN KEY (`customer_id`)
                    REFERENCES `customer` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $exists = $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
            ['activecampaign_connection', 'channel_consent_settings'],
        );
        if ($exists === false) {
            $connection->executeStatement('ALTER TABLE `activecampaign_connection` ADD COLUMN `channel_consent_settings` JSON NULL');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
