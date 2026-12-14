<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Refresh;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkLaneMessageInterface;

/**
 * Refreshes the tags, list statuses and score values of one customer's contact (after a login).
 */
final readonly class RefreshContactDataMessage extends AbstractOperationMessage implements BulkLaneMessageInterface
{
    public function __construct(
        string $connectionId,
        public string $customerId,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->customerId, $attempt);
    }
}
