<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

/**
 * One normalised snapshot row. Metrics are integers (counts, minor units of money) or short
 * strings (currency); rates are computed when the report is read, never stored.
 */
final readonly class ReportRow
{
    /**
     * @param array<string, int|string> $metrics
     */
    public function __construct(
        public string $remoteId,
        public ?string $name,
        public array $metrics,
        public ?string $status = null,
        public ?\DateTimeImmutable $sentAt = null,
        public string $period = '',
        public ?string $parentId = null,
    ) {
    }
}
