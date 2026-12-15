<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Flow;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Coupon\Assignment\CouponSource;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\CouponModule;
use Mvx\ActiveCampaign\Coupon\Issue\CouponIssuer;
use Mvx\ActiveCampaign\Coupon\Issue\CouponSubject;
use Mvx\ActiveCampaign\Flow\Execution\FlowActionExecutorInterface;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Flow action "Give an ActiveCampaign coupon code": the code is written into the campaign's field
 * of the contact. Needs the coupons module of the connection; an exhausted pool is retried.
 */
final readonly class CouponActionExecutor implements FlowActionExecutorInterface
{
    public function __construct(
        private ConnectionResolver $resolver,
        private CouponCampaignStore $campaigns,
        private CouponIssuer $issuer,
        private CouponModule $module,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function types(): array
    {
        return [FlowActionType::IssueCoupon];
    }

    public function execute(ActiveCampaignClient $client, FlowActionMessage $message, \Closure $contactId): void
    {
        $campaignId = \is_string($message->config['campaignId'] ?? null) ? $message->config['campaignId'] : '';
        $campaign = $this->campaigns->find($campaignId);
        if ($campaign === null || $campaign->connectionId !== $message->connectionId
            || !$this->module->isOn($this->resolver->get($message->connectionId, Context::createCLIContext()))) {
            $this->logger->info('Flow action skipped: the coupon campaign or the coupons module is off', ['connectionId' => $message->connectionId, 'campaignId' => $campaignId]);

            return;
        }

        $this->issuer->issue($client, $campaign, new CouponSubject($message->email, $message->contactId), CouponSource::Flow, $contactId);
    }
}
