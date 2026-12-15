<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Pool;

use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RefillPoolHandler
{
    public function __construct(
        private CouponCampaignStore $campaigns,
        private PoolRefiller $refiller,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(RefillPoolMessage $message): void
    {
        $campaign = $this->campaigns->find($message->campaignId);
        if ($campaign !== null && $campaign->active) {
            $this->refiller->refill($campaign, $this->clock->now());
        }
    }
}
