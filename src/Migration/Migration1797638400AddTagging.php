<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Tagging: tag prefix, event tag options and the time of the last tag rule change (re-check prompt)
 * of a connection, the cache of ActiveCampaign tag ids and the event tags a contact earned.
 */
final class Migration1797638400AddTagging extends MigrationStep
{
    private const COLUMNS = [
        'tag_prefix' => "ADD COLUMN `tag_prefix` VARCHAR(32) NOT NULL DEFAULT 'shopware:' AFTER `default_tags`",
        'event_tags' => 'ADD COLUMN `event_tags` JSON NULL AFTER `tag_prefix`',
        'tag_rules_changed_at' => 'ADD COLUMN `tag_rules_changed_at` DATETIME(3) NULL AFTER `field_mapping_changed_at`',
    ];

    public function getCreationTimestamp(): int
    {
        return 1797638400;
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

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_remote_tag` (
                `connection_id` BINARY(16) NOT NULL,
                `name_lower` VARCHAR(255) NOT NULL,
                `tag_id` INT UNSIGNED NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `fetched_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`connection_id`, `name_lower`),
                CONSTRAINT `fk.activecampaign_remote_tag.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_contact_event_tag` (
                `connection_id` BINARY(16) NOT NULL,
                `entity_name` VARCHAR(64) NOT NULL,
                `entity_id` BINARY(16) NOT NULL,
                `tag_key` VARCHAR(32) NOT NULL,
                `customer_id` BINARY(16) NULL,
                `newsletter_recipient_id` BINARY(16) NULL,
                `occurred_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`connection_id`, `entity_name`, `entity_id`, `tag_key`),
                KEY `idx.activecampaign_contact_event_tag.customer_id` (`customer_id`),
                KEY `idx.activecampaign_contact_event_tag.newsletter_recipient_id` (`newsletter_recipient_id`),
                CONSTRAINT `fk.activecampaign_contact_event_tag.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_contact_event_tag.customer_id` FOREIGN KEY (`customer_id`)
                    REFERENCES `customer` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_contact_event_tag.newsletter_recipient_id` FOREIGN KEY (`newsletter_recipient_id`)
                    REFERENCES `newsletter_recipient` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }
}
