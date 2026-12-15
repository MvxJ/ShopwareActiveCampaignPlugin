<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Pool;

/**
 * The parts of a Shopware promotion that decide whether its individual codes can be given out.
 */
final readonly class PromotionState
{
    public function __construct(
        public bool $exists,
        public bool $active = false,
        public bool $useCodes = false,
        public bool $useIndividualCodes = false,
        public ?string $pattern = null,
        public ?\DateTimeImmutable $validFrom = null,
        public ?\DateTimeImmutable $validUntil = null,
        public ?string $name = null,
    ) {
    }

    /**
     * @return string|null why no code of the promotion can be used, null when they can
     */
    public function problem(\DateTimeImmutable $now): ?string
    {
        return match (true) {
            !$this->exists => 'promotion_missing',
            !$this->active => 'promotion_inactive',
            !$this->useCodes || !$this->useIndividualCodes => 'individual_codes_off',
            $this->validUntil !== null && $this->validUntil <= $now => 'promotion_expired',
            default => null,
        };
    }
}
