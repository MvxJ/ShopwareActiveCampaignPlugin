<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Webhooks (ActiveCampaign to Shopware): the inbox of received events, the read model of the
 * remote contact state (list statuses, tags, bounces) and the webhook columns of a connection
 * (encrypted token, registration result, subscribe sources, bounce action).
 */
final class Migration1797984000AddWebhooks extends MigrationStep
{
    private const COLUMNS = [
        'webhook_token_ciphertext' => 'ADD COLUMN `webhook_token_ciphertext` TEXT NULL AFTER `tracking_setup`',
        'webhook_token_hint' => 'ADD COLUMN `webhook_token_hint` VARCHAR(8) NULL AFTER `webhook_token_ciphertext`',
        'webhook_setup' => 'ADD COLUMN `webhook_setup` JSON NULL AFTER `webhook_token_hint`',
        'webhook_subscribe_sources' => 'ADD COLUMN `webhook_subscribe_sources` JSON NULL AFTER `webhook_setup`',
        'webhook_bounce_action' => 'ADD COLUMN `webhook_bounce_action` VARCHAR(16) NULL AFTER `webhook_subscribe_sources`',
    ];

    public function getCreationTimestamp(): int
    {
        return 1797984000;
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

        $constraint = $connection->fetchOne(
            'SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE `CONSTRAINT_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `CONSTRAINT_NAME` = ?',
            ['activecampaign_connection', 'json.activecampaign_connection.webhook_setup'],
        );
        if ($constraint === false) {
            $connection->executeStatement(
                'ALTER TABLE `activecampaign_connection`
                    ADD CONSTRAINT `json.activecampaign_connection.webhook_setup` CHECK (JSON_VALID(`webhook_setup`)),
                    ADD CONSTRAINT `json.activecampaign_connection.webhook_subscribe_sources` CHECK (JSON_VALID(`webhook_subscribe_sources`))',
            );
        }

        $connection->executeStatement(
            'CREATE TABLE IF NOT EXISTS `activecampaign_webhook_event` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `dedupe_hash` CHAR(64) NOT NULL,
                `type` VARCHAR(64) NOT NULL,
                `source` VARCHAR(32) NULL,
                `occurred_at` DATETIME(3) NULL,
                `payload` JSON NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `error` VARCHAR(255) NULL,
                `received_at` DATETIME(3) NOT NULL,
                `processed_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_webhook_event.dedupe` (`connection_id`, `dedupe_hash`),
                KEY `idx.activecampaign_webhook_event.status` (`status`, `received_at`),
                CONSTRAINT `json.activecampaign_webhook_event.payload` CHECK (JSON_VALID(`payload`)),
                CONSTRAINT `fk.activecampaign_webhook_event.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );

        $connection->executeStatement(
            'CREATE TABLE IF NOT EXISTS `activecampaign_remote_contact` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `remote_id` VARCHAR(64) NOT NULL,
                `email` VARCHAR(255) NULL,
                `customer_id` BINARY(16) NULL,
                `newsletter_recipient_id` BINARY(16) NULL,
                `tags` JSON NULL,
                `list_statuses` JSON NULL,
                `bounce_type` VARCHAR(16) NULL,
                `bounced_at` DATETIME(3) NULL,
                `last_event_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_remote_contact.remote` (`connection_id`, `remote_id`),
                KEY `idx.activecampaign_remote_contact.customer` (`customer_id`),
                CONSTRAINT `json.activecampaign_remote_contact.tags` CHECK (JSON_VALID(`tags`)),
                CONSTRAINT `json.activecampaign_remote_contact.list_statuses` CHECK (JSON_VALID(`list_statuses`)),
                CONSTRAINT `fk.activecampaign_remote_contact.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_remote_contact.customer_id` FOREIGN KEY (`customer_id`)
                    REFERENCES `customer` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_remote_contact.newsletter_recipient_id` FOREIGN KEY (`newsletter_recipient_id`)
                    REFERENCES `newsletter_recipient` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
