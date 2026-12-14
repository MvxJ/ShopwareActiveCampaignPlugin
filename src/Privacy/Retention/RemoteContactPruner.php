<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Retention;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\ConfigKey;

/**
 * Local copies of ActiveCampaign contacts that belong to no Shopware record (contacts known from
 * webhooks only) are deleted when no event arrived for remoteContactRetentionDays.
 */
final readonly class RemoteContactPruner implements RetentionPrunerInterface
{
    public function __construct(
        private Connection $connection,
        private RetentionSettings $settings,
    ) {
    }

    public function name(): string
    {
        return 'remote_contacts';
    }

    public function prune(\DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM `activecampaign_remote_contact`
             WHERE `customer_id` IS NULL AND `newsletter_recipient_id` IS NULL
               AND COALESCE(`last_event_at`, `updated_at`, `created_at`) < :before',
            ['before' => RetentionSettings::date($this->settings->cutoff(ConfigKey::REMOTE_CONTACT_RETENTION_DAYS, $now))],
        );
    }
}
