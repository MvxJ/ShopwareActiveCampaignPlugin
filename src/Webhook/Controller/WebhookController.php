<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Controller;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventMessage;
use Mvx\ActiveCampaign\Webhook\Security\FailedAuthThrottle;
use Mvx\ActiveCampaign\Webhook\Security\WebhookSignatureVerifier;
use Mvx\ActiveCampaign\Webhook\Security\WebhookTokenStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public endpoint for ActiveCampaign webhooks (API route scope without authentication, so it
 * works without a storefront and needs no CSRF token). The path keeps the URL contract of the
 * connection removal: /mvx-active-campaign/webhook/<connection id>.
 *
 * Checks, with constant work and without calling ActiveCampaign: body size (413), failed
 * authentications of the IP (429), connection and token (403, logged without token or body), the
 * optional signature header (403), connection and module switched on (else 202 "ignored", never
 * 410: ActiveCampaign would disable the webhook for good). The delivery is stored in the inbox
 * before the answer (202); a repeated delivery is answered 202 without a second message.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class WebhookController
{
    public const MAX_BODY_BYTES = 262144;

    public function __construct(
        private WebhookTokenStore $tokens,
        private FailedAuthThrottle $throttle,
        private ConnectionResolver $resolver,
        private ModuleConfig $moduleConfig,
        private WebhookEventStore $inbox,
        private SyncDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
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
        $body = (string) $request->getContent();
        if (\strlen($body) > self::MAX_BODY_BYTES) {
            return self::answer('payload_too_large', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $ip = $request->getClientIp();
        if ($this->throttle->isBlocked($ip)) {
            return self::answer('too_many_failures', Response::HTTP_TOO_MANY_REQUESTS);
        }

        $connectionId = strtolower($connectionId);
        $data = $request->request->all();
        $type = \is_string($data['type'] ?? null) ? mb_substr($data['type'], 0, 64) : null;
        if (!Uuid::isValid($connectionId) || !$this->tokens->matches($connectionId, $token)) {
            return $this->refuse($connectionId, $ip, $type, 'invalid_token');
        }

        $signature = $request->headers->get(WebhookSignatureVerifier::HEADER);
        if ($signature !== null && !WebhookSignatureVerifier::verify($body, $signature, WebhookTokenStore::signingSecret($token))) {
            return $this->refuse($connectionId, $ip, $type, 'invalid_signature');
        }

        $connection = $this->resolver->get($connectionId, $context);
        if ($connection === null || !ConnectionResolver::isUsable($connection)
            || !$this->moduleConfig->isEnabled(Module::Webhooks) || !ConnectionModuleGate::allows($connection, Module::Webhooks)) {
            return self::answer('ignored', Response::HTTP_ACCEPTED);
        }

        $payload = WebhookPayload::fromArray($data);
        if (!$payload->isSupported()) {
            return self::answer('ignored', Response::HTTP_ACCEPTED);
        }

        $eventId = $this->inbox->insert($connectionId, $payload, $data, new \DateTimeImmutable());
        if ($eventId === null) {
            return self::answer('duplicate', Response::HTTP_ACCEPTED);
        }
        $this->dispatcher->dispatch(new ProcessWebhookEventMessage($connectionId, $eventId));

        return self::answer('accepted', Response::HTTP_ACCEPTED);
    }

    private function refuse(string $connectionId, ?string $ip, ?string $type, string $reason): Response
    {
        $this->throttle->fail($ip);
        $this->logger->warning('ActiveCampaign webhook refused: {reason}', [
            'reason' => $reason,
            'connectionId' => Uuid::isValid($connectionId) ? $connectionId : null,
            'ip' => $ip,
            'type' => $type,
        ]);

        return self::answer('forbidden', Response::HTTP_FORBIDDEN);
    }

    private static function answer(string $status, int $code): JsonResponse
    {
        return new JsonResponse(['status' => $status], $code);
    }
}
