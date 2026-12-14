<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * CMS forms: the submissions table (queue inbox and consent proof) and the connection switch that
 * sends the Shopware contact form to ActiveCampaign (off by default, with a tag, without a list).
 */
final class Migration1798070400AddCmsForms extends MigrationStep
{
    private const COLUMNS = [
        'contact_form_sync' => 'ADD COLUMN `contact_form_sync` TINYINT(1) NOT NULL DEFAULT 0 AFTER `webhook_bounce_action`',
        'contact_form_tag' => 'ADD COLUMN `contact_form_tag` VARCHAR(255) NULL AFTER `contact_form_sync`',
    ];

    public function getCreationTimestamp(): int
    {
        return 1798070400;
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
            'CREATE TABLE IF NOT EXISTS `activecampaign_form_submission` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NOT NULL,
                `cms_slot_id` BINARY(16) NULL,
                `language_id` BINARY(16) NULL,
                `source` VARCHAR(16) NOT NULL,
                `email` VARCHAR(255) NULL,
                `email_hash` CHAR(64) NOT NULL,
                `payload` JSON NULL,
                `consent_given` TINYINT(1) NOT NULL DEFAULT 0,
                `consent_text` TEXT NULL,
                `status` VARCHAR(32) NOT NULL,
                `confirm_hash` CHAR(64) NULL,
                `ip_hash` CHAR(64) NULL,
                `attempts` INT NOT NULL DEFAULT 0,
                `error` VARCHAR(255) NULL,
                `next_attempt_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `confirmed_at` DATETIME(3) NULL,
                `sent_at` DATETIME(3) NULL,
                `blanked_at` DATETIME(3) NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.activecampaign_form_submission.status` (`status`, `created_at`),
                KEY `idx.activecampaign_form_submission.email_hash` (`email_hash`),
                CONSTRAINT `json.activecampaign_form_submission.payload` CHECK (JSON_VALID(`payload`)),
                CONSTRAINT `fk.activecampaign_form_submission.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
