<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

/**
 * Result of a finished bulk batch. Records in neither list are retried with backoff.
 */
final readonly class BulkOutcome
{
    /**
     * @param array<string, WriteResult> $synced keyed by entity id
     * @param array<string, string>      $failed error message keyed by entity id (not retried)
     */
    public function __construct(
        public array $synced,
        public array $failed = [],
    ) {
    }
}
