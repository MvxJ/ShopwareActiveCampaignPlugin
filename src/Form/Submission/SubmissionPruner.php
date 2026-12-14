<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Submission;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Privacy\Retention\RetentionPrunerInterface;
use Mvx\ActiveCampaign\Privacy\Retention\RetentionSettings;

/**
 * Run by the sync prune task: unconfirmed submissions expire after the confirmation window, and the
 * personal values of finished submissions are blanked after the retention period (plugin setting,
 * default 30 days).
 */
final readonly class SubmissionPruner implements RetentionPrunerInterface
{
    public const DEFAULT_RETENTION_DAYS = 30;

    public function __construct(
        private SubmissionStore $store,
        private RetentionSettings $settings,
    ) {
    }

    public function name(): string
    {
        return 'form_submissions';
    }

    public function prune(\DateTimeImmutable $now): int
    {
        return $this->run($now);
    }

    public function run(\DateTimeImmutable $now): int
    {
        $expired = $this->store->expirePending($now->modify('-' . ConfirmToken::VALID_DAYS . ' days'), $now);

        return $expired + $this->store->blank($this->settings->cutoff(ConfigKey::FORM_RETENTION_DAYS, $now), $now);
    }
}
