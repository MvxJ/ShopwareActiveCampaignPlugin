<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Controller;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventMessage;
use Mvx\ActiveCampaign\Webhook\Security\InboundGuard;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public endpoint for ActiveCampaign webhooks (API route scope without authentication, so it
 * works without a storefront and needs no CSRF token). The path keeps the URL contract of the
 * connection removal: /mvx-active-campaign/webhook/<connection id>.
 *
 * The checks of InboundGuard come first (size 413, throttle 429, token and signature 403, module
 * off 202 "ignored", never 410). The delivery is stored in the inbox before the answer (202); a
 * repeated delivery is answered 202 without a second message.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class WebhookController
{
    public const MAX_BODY_BYTES = InboundGuard::MAX_BODY_BYTES;

    public function __construct(
        private InboundGuard $guard,
        private WebhookEventStore $inbox,
        private SyncDispatcher $dispatcher,
    ) {
    }

    #[Route(
        path: '/api/mvx-active-campaign/webhook/{connectionId}/{token}',
        name: 'api.mvx-active-campaign.webhook',
        defaults: ['auth_required' => false],
        methods: ['POST'],
    )]
    public function receive(string $connectionId, string $token, Request $request, Context $context): Response
    {
        $data = $request->request->all();
        $type = \is_string($data['type'] ?? null) ? mb_substr($data['type'], 0, 64) : null;
        $check = $this->guard->check($connectionId, $token, $request, $context, Module::Webhooks, $type);
        if ($check->response !== null || $check->connection === null) {
            return $check->response ?? InboundGuard::answer('ignored', Response::HTTP_ACCEPTED);
        }

        $payload = WebhookPayload::fromArray($data);
        if (!$payload->isSupported()) {
            return InboundGuard::answer('ignored', Response::HTTP_ACCEPTED);
        }

        $eventId = $this->inbox->insert($check->connection->getId(), $payload, $data, new \DateTimeImmutable());
        if ($eventId === null) {
            return InboundGuard::answer('duplicate', Response::HTTP_ACCEPTED);
        }
        $this->dispatcher->dispatch(new ProcessWebhookEventMessage($check->connection->getId(), $eventId));

        return InboundGuard::answer('accepted', Response::HTTP_ACCEPTED);
    }
}
