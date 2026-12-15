<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Redemption;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * A code of a campaign was used in an order: tags the contact the code was given to.
 */
final readonly class CouponRedeemedMessage extends AbstractOperationMessage
{
    public function __construct(
        string $connectionId,
        public string $campaignId,
        public int $contactId,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->campaignId, $this->contactId, $attempt);
    }
}
