<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Log;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Deletes event log entries older than the configured retention (logRetentionDays, default 30).
 * Run by the scheduled task sync_prune.
 */
final readonly class LogPruner
{
    public function __construct(
        private LogStore $store,
        private SystemConfigService $config,
    ) {
    }

    public function run(\DateTimeImmutable $now): int
    {
        $days = $this->config->getInt(ConfigKey::LOG_RETENTION_DAYS);

        return $this->store->prune($now->modify('-' . ($days > 0 ? $days : LogStore::DEFAULT_RETENTION_DAYS) . ' days'));
    }
}
