<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Refresh;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkLaneMessageInterface;

/**
 * Pulls the members of the tags and lists that Rule Builder conditions reference (one connection).
 */
final readonly class RuleDataPullMessage extends AbstractOperationMessage implements BulkLaneMessageInterface
{
    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $attempt);
    }
}
