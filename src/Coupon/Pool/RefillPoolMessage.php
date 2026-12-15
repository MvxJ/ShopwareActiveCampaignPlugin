<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Pool;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Refills the code pool of a campaign after an issue left fewer free codes than its low watermark.
 */
final readonly class RefillPoolMessage extends AbstractOperationMessage
{
    public function __construct(
        string $connectionId,
        public string $campaignId,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->campaignId, $attempt);
    }
}
