<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Assignment;

/**
 * A code given to a person in a campaign. The code state (still there, used in Shopware, promotion
 * of the code) is read with the assignment, so the issuer can decide whether to give a new one.
 */
final readonly class CouponAssignment
{
    public function __construct(
        public string $id,
        public string $campaignId,
        public ?string $codeId,
        public string $code,
        public ?string $remoteContactId,
        public AssignmentStatus $status,
        public ?\DateTimeImmutable $expiresAt,
        public bool $codeExists = true,
        public bool $codeUsed = false,
        public ?string $codePromotionId = null,
    ) {
    }
}
