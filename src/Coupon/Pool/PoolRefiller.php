<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Pool;

use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStore;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignStatus;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Promotion\PromotionException;
use Shopware\Core\Checkout\Promotion\Util\PromotionCodeService;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Keeps the code pool of a campaign filled: below the low watermark it generates a batch of
 * individual codes with the core PromotionCodeService (the promotion's own pattern; at most
 * max_codes codes in total) and records the campaign status. A pattern that allows no further
 * codes or an unusable promotion marks the campaign broken. One refill per campaign at a time.
 */
final readonly class PoolRefiller
{
    public const INLINE_BATCH = 20;

    public function __construct(
        private CouponCampaignStore $campaigns,
        private AssignmentStore $assignments,
        private PromotionInspector $promotions,
        private PromotionCodeService $codes,
        private LockFactory $locks,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param int|null $amount codes to add whatever the watermark (null: refill below the watermark with the campaign's batch)
     */
    public function refill(CouponCampaign $campaign, \DateTimeImmutable $now, ?int $amount = null): RefillResult
    {
        $problem = $this->promotions->inspect($campaign->promotionId)->problem($now);
        if ($problem !== null || $campaign->promotionId === null) {
            return $this->record($campaign, CampaignStatus::Broken, $problem ?? 'promotion_missing', 0, 0, 0, $now);
        }
        $promotionId = $campaign->promotionId;

        $lock = $this->locks->createLock('mvx_active_campaign.coupon_refill.' . $campaign->id, 60);
        if (!$lock->acquire(true)) {
            $free = $this->assignments->freeCodes($promotionId);

            return new RefillResult($campaign->status, $campaign->statusReason, 0, $free, $this->assignments->totalCodes($promotionId));
        }

        try {
            $free = $this->assignments->freeCodes($promotionId);
            $total = $this->assignments->totalCodes($promotionId);
            $wanted = $amount ?? ($free < max(1, $campaign->lowWatermark) ? $campaign->refillBatch : 0);
            if ($campaign->maxCodes !== null) {
                $wanted = min($wanted, max(0, $campaign->maxCodes - $total));
            }

            $added = 0;
            if ($wanted > 0) {
                try {
                    $this->codes->addIndividualCodes($promotionId, $wanted, Context::createCLIContext());
                    $added = $this->assignments->totalCodes($promotionId) - $total;
                } catch (PromotionException $error) {
                    $this->logger->error('Coupon codes could not be generated: {message}', ['campaign' => $campaign->key, 'connectionId' => $campaign->connectionId, 'message' => $error->getMessage()]);

                    return $this->record($campaign, CampaignStatus::Broken, 'pattern_exhausted', 0, $free, $total, $now);
                }
            }

            $free = $this->assignments->freeCodes($promotionId);
            $reason = $campaign->maxCodes !== null && $total + $added >= $campaign->maxCodes ? 'max_codes_reached' : null;
            $status = match (true) {
                $free === 0 => CampaignStatus::Exhausted,
                $free < $campaign->lowWatermark => CampaignStatus::Low,
                default => CampaignStatus::Ok,
            };

            return $this->record($campaign, $status, $status === CampaignStatus::Ok ? null : $reason, $added, $free, $total + $added, $now);
        } finally {
            $lock->release();
        }
    }

    private function record(CouponCampaign $campaign, CampaignStatus $status, ?string $reason, int $added, int $free, int $total, \DateTimeImmutable $now): RefillResult
    {
        if ($this->campaigns->setStatus($campaign->id, $status, $reason, $now) && $status->needsAttention()) {
            $this->logger->error('Coupon campaign {campaign} is {status}: {reason}', [
                'campaign' => $campaign->key,
                'connectionId' => $campaign->connectionId,
                'status' => $status->value,
                'reason' => $reason ?? 'no free code',
            ]);
        }

        return new RefillResult($status, $reason, $added, $free, $total);
    }
}
