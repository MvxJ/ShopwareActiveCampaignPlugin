<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Issue;

/**
 * The person who gets a code: the e-mail address (only its keyed hash is stored), the
 * ActiveCampaign contact id when the caller knows it and the Shopware customer when there is one.
 */
final readonly class CouponSubject
{
    public function __construct(
        public string $email,
        public ?int $remoteContactId = null,
        public ?string $customerId = null,
    ) {
    }
}
