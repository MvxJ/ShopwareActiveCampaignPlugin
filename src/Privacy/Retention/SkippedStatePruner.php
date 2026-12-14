<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Retention;

use Mvx\ActiveCampaign\Sync\State\SyncStateStore;

/**
 * Skipped sync rows (records that are deliberately not sent) are removed after 30 days.
 */
final readonly class SkippedStatePruner implements RetentionPrunerInterface
{
    public const KEEP_DAYS = 30;

    public function __construct(
        private SyncStateStore $store,
    ) {
    }

    public function name(): string
    {
        return 'skipped_states';
    }

    public function prune(\DateTimeImmutable $now): int
    {
        return $this->store->pruneSkipped($now->modify('-' . self::KEEP_DAYS . ' days'));
    }
}
