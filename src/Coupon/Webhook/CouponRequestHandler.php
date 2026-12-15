<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Webhook;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Coupon\Assignment\CouponSource;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\Issue\IssueCouponMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Webhook\Handler\HandlerResult;
use Mvx\ActiveCampaign\Webhook\Handler\ModuleBoundWebhookEventHandlerInterface;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;

/**
 * Turns a stored coupon request into an IssueCouponMessage (retried while the pool is exhausted).
 */
final readonly class CouponRequestHandler implements ModuleBoundWebhookEventHandlerInterface
{
    public function __construct(
        private CouponCampaignStore $campaigns,
        private SyncDispatcher $dispatcher,
    ) {
    }

    public function types(): array
    {
        return [CouponRequest::TYPE];
    }

    public function module(): Module
    {
        return Module::Coupons;
    }

    public function handle(WebhookPayload $payload, ConnectionEntity $connection): HandlerResult
    {
        $key = \is_string($payload->raw['campaign'] ?? null) ? $payload->raw['campaign'] : '';
        $campaign = $key === '' ? null : $this->campaigns->findByKey($connection->getId(), $key);
        if ($campaign === null || !$campaign->active) {
            return HandlerResult::ignored('unknown_campaign');
        }
        $request = CouponRequest::fromArray($payload->raw);
        if ($request === null) {
            return HandlerResult::ignored(HandlerResult::NO_CONTACT_ID);
        }

        $this->dispatcher->dispatch(new IssueCouponMessage($connection->getId(), $campaign->id, $request->contactId, $request->email, CouponSource::Webhook->value));

        return HandlerResult::processed('queued');
    }
}
