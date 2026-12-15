<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Controller;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignKey;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\Webhook\CouponRequest;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventMessage;
use Mvx\ActiveCampaign\Webhook\Security\InboundGuard;
use Shopware\Core\Framework\Context;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public endpoint for the webhook action of an ActiveCampaign automation: "give this contact a code
 * of the campaign". Same checks as the webhook endpoint (InboundGuard: 413, 429, 403, module off
 * 202 "ignored"); an unknown or switched-off campaign is answered 202 "ignored", never 410. The
 * request is stored in the webhook inbox before the answer (202) and issued in the queue, so the
 * automation never waits for ActiveCampaign. The code reaches the contact's field a few seconds
 * later: the automation waits for the field ("Wait until SW_COUPON_<KEY> is not blank").
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class CouponWebhookController
{
    public function __construct(
        private InboundGuard $guard,
        private CouponCampaignStore $campaigns,
        private WebhookEventStore $inbox,
        private SyncDispatcher $dispatcher,
        private ClockInterface $clock,
    ) {
    }

    #[Route(
        path: '/api/mvx-active-campaign/coupon/{connectionId}/{token}/{campaignKey}',
        name: 'api.mvx-active-campaign.coupon',
        defaults: ['auth_required' => false],
        methods: ['POST'],
    )]
    public function request(string $connectionId, string $token, string $campaignKey, Request $request, Context $context): Response
    {
        $check = $this->guard->check($connectionId, $token, $request, $context, Module::Coupons, CouponRequest::TYPE);
        if ($check->response !== null || $check->connection === null) {
            return $check->response ?? InboundGuard::answer('ignored', Response::HTTP_ACCEPTED);
        }

        $key = CampaignKey::isValid($campaignKey) ? $campaignKey : null;
        $campaign = $key === null ? null : $this->campaigns->findByKey($check->connection->getId(), $key);
        if ($campaign === null || !$campaign->active) {
            return InboundGuard::answer('ignored', Response::HTTP_ACCEPTED);
        }

        $data = $request->request->all();
        if ($data === [] && str_contains((string) $request->headers->get('Content-Type'), 'json')) {
            $decoded = json_decode((string) $request->getContent(), true);
            $data = \is_array($decoded) ? $decoded : [];
        }
        $couponRequest = CouponRequest::fromArray($data);
        if ($couponRequest === null) {
            return InboundGuard::answer('ignored', Response::HTTP_ACCEPTED);
        }

        $now = $this->clock->now();
        $stored = $couponRequest->toInbox($campaign->key);
        $eventId = $this->inbox->insert($campaign->connectionId, WebhookPayload::fromArray($stored), $stored, $now, CouponRequest::dedupeData($stored, $now));
        if ($eventId === null) {
            return InboundGuard::answer('duplicate', Response::HTTP_ACCEPTED);
        }
        $this->dispatcher->dispatch(new ProcessWebhookEventMessage($campaign->connectionId, $eventId));

        return InboundGuard::answer('accepted', Response::HTTP_ACCEPTED);
    }
}
