<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkLaneMessageInterface;

/**
 * Refreshes the report snapshot of a connection. Runs on the bulk lane, so it never delays live
 * changes; a failed run is not retried (the next scheduled run refreshes again).
 */
final readonly class RefreshReportMessage extends AbstractOperationMessage implements BulkLaneMessageInterface
{
    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $attempt);
    }
}
