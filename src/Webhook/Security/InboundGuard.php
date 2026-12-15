<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Security;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks shared by the public endpoints that ActiveCampaign calls (webhooks, coupon requests), with
 * constant work and without calling ActiveCampaign: body size (413), failed authentications of the
 * IP (429), connection and token (403, logged without token or body), the optional signature
 * header (403), connection and module switched on (else 202 "ignored", never 410: ActiveCampaign
 * would disable the webhook for good).
 */
final readonly class InboundGuard
{
    public const MAX_BODY_BYTES = 262144;

    public function __construct(
        private WebhookTokenStore $tokens,
        private FailedAuthThrottle $throttle,
        private ConnectionResolver $resolver,
        private ModuleConfig $moduleConfig,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param string $type short description of the delivery for the log (never the body)
     */
    public function check(string $connectionId, #[\SensitiveParameter] string $token, Request $request, Context $context, Module $module, ?string $type): InboundCheck
    {
        $body = (string) $request->getContent();
        if (\strlen($body) > self::MAX_BODY_BYTES) {
            return InboundCheck::answer(self::answer('payload_too_large', Response::HTTP_REQUEST_ENTITY_TOO_LARGE));
        }

        $ip = $request->getClientIp();
        if ($this->throttle->isBlocked($ip)) {
            return InboundCheck::answer(self::answer('too_many_failures', Response::HTTP_TOO_MANY_REQUESTS));
        }

        $connectionId = strtolower($connectionId);
        if (!Uuid::isValid($connectionId) || !$this->tokens->matches($connectionId, $token)) {
            return InboundCheck::answer($this->refuse($connectionId, $ip, $type, 'invalid_token'));
        }

        $signature = $request->headers->get(WebhookSignatureVerifier::HEADER);
        if ($signature !== null && !WebhookSignatureVerifier::verify($body, $signature, WebhookTokenStore::signingSecret($token))) {
            return InboundCheck::answer($this->refuse($connectionId, $ip, $type, 'invalid_signature'));
        }

        $connection = $this->resolver->get($connectionId, $context);
        if ($connection === null || !ConnectionResolver::isUsable($connection)
            || !$this->moduleConfig->isEnabled($module) || !ConnectionModuleGate::allows($connection, $module)) {
            return InboundCheck::answer(self::answer('ignored', Response::HTTP_ACCEPTED));
        }

        return InboundCheck::accept($connection);
    }

    public static function answer(string $status, int $code): JsonResponse
    {
        return new JsonResponse(['status' => $status], $code);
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
}
