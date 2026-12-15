<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Privacy;

use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizedFieldSourceInterface;

/**
 * The coupon fields (SW_COUPON_*) of the connection's campaigns are blanked when a contact is anonymised.
 */
final readonly class CouponFieldSource implements AnonymizedFieldSourceInterface
{
    public function __construct(
        private CouponCampaignStore $campaigns,
    ) {
    }

    public function fieldIds(string $connectionId): array
    {
        return $this->campaigns->fieldIds($connectionId);
    }
}
