<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Assignment;

/**
 * Result of a reservation: the new assignment, the active assignment a parallel request of the same
 * person created first, or no free code.
 */
final readonly class ReserveOutcome
{
    private function __construct(
        public ?CouponAssignment $assignment,
        public bool $existing,
    ) {
    }

    public static function reserved(CouponAssignment $assignment): self
    {
        return new self($assignment, false);
    }

    public static function existing(CouponAssignment $assignment): self
    {
        return new self($assignment, true);
    }

    public static function exhausted(): self
    {
        return new self(null, false);
    }
}
