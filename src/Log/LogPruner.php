<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Log;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Privacy\Retention\RetentionPrunerInterface;
use Mvx\ActiveCampaign\Privacy\Retention\RetentionSettings;

/**
 * Deletes event log entries older than the configured retention (logRetentionDays, default 30).
 * Run by the scheduled task sync_prune.
 */
final readonly class LogPruner implements RetentionPrunerInterface
{
    public function __construct(
        private LogStore $store,
        private RetentionSettings $settings,
    ) {
    }

    public function name(): string
    {
        return 'log';
    }

    public function prune(\DateTimeImmutable $now): int
    {
        return $this->run($now);
    }

    public function run(\DateTimeImmutable $now): int
    {
        return $this->store->prune($this->settings->cutoff(ConfigKey::LOG_RETENTION_DAYS, $now));
    }
}
