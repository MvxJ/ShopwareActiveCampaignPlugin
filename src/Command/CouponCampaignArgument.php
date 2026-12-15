<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * The campaign argument of the coupon commands: a campaign id, or a key that is unique among the
 * campaigns (of the --connection when given).
 */
final class CouponCampaignArgument
{
    private function __construct()
    {
    }

    /**
     * @return CouponCampaign|string the campaign or the error message
     */
    public static function resolve(CouponCampaignStore $campaigns, string $value, ?string $connectionId): CouponCampaign|string
    {
        if (Uuid::isValid($value)) {
            return $campaigns->find(strtolower($value)) ?? 'Unknown coupon campaign id.';
        }
        $matches = array_values(array_filter(
            $campaigns->list($connectionId),
            static fn (CouponCampaign $campaign): bool => $campaign->key === $value,
        ));

        return match (\count($matches)) {
            1 => $matches[0],
            0 => \sprintf('No coupon campaign with the key "%s".', $value),
            default => \sprintf('The key "%s" is used by several connections; add --connection.', $value),
        };
    }
}
