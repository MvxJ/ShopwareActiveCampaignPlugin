<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Health;

use Mvx\ActiveCampaign\Coupon\Campaign\CampaignStatus;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Health\HealthCheck;
use Mvx\ActiveCampaign\Health\HealthCheckContributorInterface;
use Mvx\ActiveCampaign\Health\HealthLevel;

/**
 * One check per active coupon campaign: low pools are a warning, exhausted or broken campaigns are
 * critical (contacts get no code).
 */
final readonly class CouponHealthContributor implements HealthCheckContributorInterface
{
    public function __construct(
        private CouponCampaignStore $campaigns,
    ) {
    }

    public function checks(?array $connectionIds): array
    {
        $checks = [];
        foreach ($this->campaigns->list(null, true) as $campaign) {
            if ($connectionIds !== null && !\in_array($campaign->connectionId, $connectionIds, true)) {
                continue;
            }
            $checks[] = new HealthCheck(
                'coupons:' . $campaign->id,
                match ($campaign->status) {
                    CampaignStatus::Ok => HealthLevel::Ok,
                    CampaignStatus::Low => HealthLevel::Warning,
                    CampaignStatus::Exhausted, CampaignStatus::Broken => HealthLevel::Critical,
                },
                \sprintf('coupon campaign %s: %s%s', $campaign->key, $campaign->status->value, $campaign->statusReason === null ? '' : ' (' . $campaign->statusReason . ')'),
                $campaign->status->value,
            );
        }

        return $checks;
    }
}
