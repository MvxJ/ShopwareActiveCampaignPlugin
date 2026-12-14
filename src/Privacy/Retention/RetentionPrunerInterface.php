<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Retention;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One cleanup of the daily retention task (Sync\Task\SyncPruneTask). Extensions with their own
 * tables add an implementation.
 */
#[AutoconfigureTag(self::TAG)]
interface RetentionPrunerInterface
{
    public const TAG = 'mvx_active_campaign.privacy.retention_pruner';

    /**
     * Short name for the log.
     */
    public function name(): string;

    /**
     * @return int affected rows
     */
    public function prune(\DateTimeImmutable $now): int;
}
