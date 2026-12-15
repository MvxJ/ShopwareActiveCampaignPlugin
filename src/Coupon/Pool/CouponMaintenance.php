<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Pool;

use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStore;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\CouponModule;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Periodic work of the coupons module (scheduled task coupon_pool, every 15 minutes):
 *
 *  - refills the pools of the active campaigns of connections with the coupons module,
 *  - blocks the Shopware codes of assignments past their own validity (code_ttl_days),
 *  - deletes reservations older than 30 days that never reached ActiveCampaign (codes return to the pool).
 */
final readonly class CouponMaintenance
{
    public const RESERVED_DAYS = 30;

    public function __construct(
        private CouponCampaignStore $campaigns,
        private AssignmentStore $assignments,
        private PoolRefiller $refiller,
        private ConnectionResolver $resolver,
        private CouponModule $module,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{refilled: int, expired: int, pruned: int}
     */
    public function run(\DateTimeImmutable $now): array
    {
        $refilled = 0;
        $context = Context::createCLIContext();
        $usable = [];
        foreach ($this->campaigns->list(null, true) as $campaign) {
            $usable[$campaign->connectionId] ??= $this->module->isOn($this->resolver->get($campaign->connectionId, $context));
            if (!$usable[$campaign->connectionId]) {
                continue;
            }
            try {
                $refilled += $this->refiller->refill($campaign, $now)->added > 0 ? 1 : 0;
            } catch (\Throwable $error) {
                $this->logger->error('Coupon pool refill failed', ['campaign' => $campaign->key, 'connectionId' => $campaign->connectionId, 'exception' => $error]);
            }
        }

        return [
            'refilled' => $refilled,
            'expired' => $this->assignments->expireDue($now),
            'pruned' => $this->assignments->pruneReserved($now->modify('-' . self::RESERVED_DAYS . ' days')),
        ];
    }
}
