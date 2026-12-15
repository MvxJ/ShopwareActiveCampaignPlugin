<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Issue;

use Mvx\ActiveCampaign\Coupon\Assignment\CouponAssignment;

/**
 * Whether a person's active code is replaced by a new one: only when it cannot be used any more
 * (deleted in Shopware, used, of another promotion than the campaign's, or past its own validity).
 * Otherwise the person keeps the code: one code per person and campaign.
 */
final class ReissueRule
{
    private function __construct()
    {
    }

    /**
     * @return string|null the reason to give a new code, null to keep the code
     */
    public static function reason(CouponAssignment $assignment, ?string $campaignPromotionId, \DateTimeImmutable $now): ?string
    {
        return match (true) {
            $assignment->codeId === null || !$assignment->codeExists => 'code_missing',
            $assignment->codeUsed => 'code_used',
            $campaignPromotionId !== null && $assignment->codePromotionId !== null && $assignment->codePromotionId !== $campaignPromotionId => 'promotion_changed',
            $assignment->expiresAt !== null && $assignment->expiresAt <= $now => 'code_expired',
            default => null,
        };
    }
}
