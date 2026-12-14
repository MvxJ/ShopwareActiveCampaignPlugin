<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Submission;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Run by the sync prune task: unconfirmed submissions expire after the confirmation window, and the
 * personal values of finished submissions are blanked after the retention period (plugin setting,
 * default 30 days).
 */
final readonly class SubmissionPruner
{
    public const DEFAULT_RETENTION_DAYS = 30;

    public function __construct(
        private SubmissionStore $store,
        private SystemConfigService $config,
    ) {
    }

    public function run(\DateTimeImmutable $now): void
    {
        $this->store->expirePending($now->modify('-' . ConfirmToken::VALID_DAYS . ' days'), $now);
        $days = $this->config->getInt(ConfigKey::FORM_RETENTION_DAYS);
        $this->store->blank($now->modify('-' . ($days > 0 ? $days : self::DEFAULT_RETENTION_DAYS) . ' days'), $now);
    }
}
