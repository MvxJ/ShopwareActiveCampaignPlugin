<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Issue;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Gives a code of a campaign to a contact (request of an ActiveCampaign automation). It carries the
 * contact id and/or the e-mail address of the request (personal data in the queue until delivery).
 */
final readonly class IssueCouponMessage extends AbstractOperationMessage
{
    public function __construct(
        string $connectionId,
        public string $campaignId,
        public ?int $contactId,
        public ?string $email,
        public string $source,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->campaignId, $this->contactId, $this->email, $this->source, $attempt);
    }
}
