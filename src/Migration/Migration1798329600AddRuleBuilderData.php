<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Rule Builder data on activecampaign_remote_contact: score values ({score id: value}), the time of
 * the last pull or login refresh, and an index for the lookup by e-mail address (guests and
 * customers that the webhooks did not link).
 */
final class Migration1798329600AddRuleBuilderData extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798329600;
    }

    public function update(Connection $connection): void
    {
        $columns = array_map('strtolower', array_keys($connection->createSchemaManager()->listTableColumns('activecampaign_remote_contact')));
        if (!\in_array('scores', $columns, true)) {
            $connection->executeStatement(
                'ALTER TABLE `activecampaign_remote_contact`
                    ADD COLUMN `scores` JSON NULL AFTER `bounced_at`,
                    ADD COLUMN `refreshed_at` DATETIME(3) NULL AFTER `last_event_at`,
                    ADD CONSTRAINT `json.activecampaign_remote_contact.scores` CHECK (JSON_VALID(`scores`)),
                    ADD KEY `idx.activecampaign_remote_contact.email` (`connection_id`, `email`)',
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
