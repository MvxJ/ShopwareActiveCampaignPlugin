<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Retention;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;

/**
 * Error messages of failed sync rows (they may quote ActiveCampaign answers) are blanked after
 * syncErrorRetentionDays; the error code stays for the statistics.
 */
final readonly class SyncErrorPruner implements RetentionPrunerInterface
{
    public function __construct(
        private Connection $connection,
        private RetentionSettings $settings,
    ) {
    }

    public function name(): string
    {
        return 'sync_errors';
    }

    public function prune(\DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement(
            'UPDATE `activecampaign_sync_state` SET `last_error` = NULL
             WHERE `status` IN (:failed, :skipped) AND `last_error` IS NOT NULL AND COALESCE(`updated_at`, `created_at`) < :before',
            [
                'failed' => SyncStatus::Failed->value,
                'skipped' => SyncStatus::Skipped->value,
                'before' => RetentionSettings::date($this->settings->cutoff(ConfigKey::SYNC_ERROR_RETENTION_DAYS, $now)),
            ],
        );
    }
}
