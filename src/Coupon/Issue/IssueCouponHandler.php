<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Issue;

use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Coupon\Assignment\CouponSource;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\CouponModule;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Issues a queued coupon request. The e-mail address is read from ActiveCampaign when the request
 * only had the contact id. An exhausted pool is retried with backoff (OperationRetrier); an
 * unusable campaign is logged and dropped.
 */
#[AsMessageHandler]
final readonly class IssueCouponHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private CouponCampaignStore $campaigns,
        private CouponIssuer $issuer,
        private CouponModule $module,
        private OperationRetrier $retrier,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(IssueCouponMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        $campaign = $this->campaigns->find($message->campaignId);
        if (!$this->module->isOn($connection) || $campaign === null || $campaign->connectionId !== $message->connectionId) {
            $this->logger->info('Coupon request dropped: the coupons module or the campaign is off', ['connectionId' => $message->connectionId, 'campaignId' => $message->campaignId]);

            return;
        }

        $this->retrier->run($message, function () use ($message, $campaign): void {
            $client = $this->clients->forConnection($message->connectionId);
            $email = $message->email ?? ($message->contactId === null ? null : $client->contacts()->get($message->contactId)->email);
            if ($email === null || trim($email) === '') {
                $this->logger->warning('Coupon request dropped: the contact has no e-mail address', ['connectionId' => $message->connectionId, 'campaign' => $campaign->key]);

                return;
            }
            $this->issuer->issue($client, $campaign, new CouponSubject($email, $message->contactId), CouponSource::tryFrom($message->source) ?? CouponSource::Webhook);
        });
    }
}
