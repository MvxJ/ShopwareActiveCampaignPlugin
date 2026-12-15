<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Coupon campaigns (a Shopware promotion with individual codes per connection, written into an
 * ActiveCampaign field) and the assignments of codes to contacts.
 *
 * `active_subject` is the keyed e-mail hash while an assignment is active (reserved or sent): one
 * such row per campaign and person, so a contact never holds two codes of one campaign. A code is
 * assigned at most once (`promotion_individual_code_id` unique; deleted codes become NULL).
 */
final class Migration1799107200AddCoupons extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1799107200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_coupon_campaign` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `key` VARCHAR(32) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `promotion_id` BINARY(16) NULL,
                `field_id` INT UNSIGNED NULL,
                `field_perstag` VARCHAR(64) NULL,
                `low_watermark` INT UNSIGNED NOT NULL DEFAULT 50,
                `refill_batch` INT UNSIGNED NOT NULL DEFAULT 200,
                `max_codes` INT UNSIGNED NULL,
                `code_ttl_days` INT UNSIGNED NULL,
                `redeemed_tag` VARCHAR(255) NULL,
                `track_redeemed` TINYINT(1) NOT NULL DEFAULT 1,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `status` VARCHAR(16) NOT NULL DEFAULT 'ok',
                `status_reason` VARCHAR(255) NULL,
                `checked_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_coupon_campaign.key` (`connection_id`, `key`),
                KEY `idx.activecampaign_coupon_campaign.promotion_id` (`promotion_id`),
                CONSTRAINT `fk.activecampaign_coupon_campaign.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_coupon_campaign.promotion_id` FOREIGN KEY (`promotion_id`)
                    REFERENCES `promotion` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_coupon_assignment` (
                `id` BINARY(16) NOT NULL,
                `campaign_id` BINARY(16) NOT NULL,
                `promotion_individual_code_id` BINARY(16) NULL,
                `code` VARCHAR(255) NOT NULL,
                `remote_contact_id` VARCHAR(32) NULL,
                `email_hash` CHAR(64) NULL,
                `customer_id` BINARY(16) NULL,
                `source` VARCHAR(16) NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `active_subject` CHAR(64) GENERATED ALWAYS AS (IF(`status` IN ('reserved', 'sent'), `email_hash`, NULL)) STORED,
                `sent_at` DATETIME(3) NULL,
                `expires_at` DATETIME(3) NULL,
                `order_id` BINARY(16) NULL,
                `order_number` VARCHAR(64) NULL,
                `redeemed_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_coupon_assignment.code_id` (`promotion_individual_code_id`),
                UNIQUE KEY `uniq.activecampaign_coupon_assignment.active_subject` (`campaign_id`, `active_subject`),
                KEY `idx.activecampaign_coupon_assignment.email_hash` (`email_hash`),
                KEY `idx.activecampaign_coupon_assignment.status` (`campaign_id`, `status`, `created_at`),
                KEY `idx.activecampaign_coupon_assignment.code` (`code`),
                CONSTRAINT `fk.activecampaign_coupon_assignment.campaign_id` FOREIGN KEY (`campaign_id`)
                    REFERENCES `activecampaign_coupon_campaign` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_coupon_assignment.code_id` FOREIGN KEY (`promotion_individual_code_id`)
                    REFERENCES `promotion_individual_code` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_coupon_assignment.customer_id` FOREIGN KEY (`customer_id`)
                    REFERENCES `customer` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
