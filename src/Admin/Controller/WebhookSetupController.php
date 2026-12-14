<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;
use Mvx\ActiveCampaign\Webhook\Security\WebhookTokenStore;
use Mvx\ActiveCampaign\Webhook\Setup\WebhookRegistrar;
use Mvx\ActiveCampaign\Webhook\Setup\WebhookUrlBuilder;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Webhook status of a connection (registration result, base URL warning, inbox counts of the last
 * 24 hours) and the actions "refresh" (register or update now) and "rotate-token" (new token, then
 * register again; the old URL stops working at once).
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class WebhookSetupController
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private WebhookRegistrar $registrar,
        private WebhookTokenStore $tokens,
        private WebhookUrlBuilder $urls,
        private WebhookEventStore $inbox,
    ) {
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/connection/{connectionId}/webhooks',
        name: 'api.action.mvx-active-campaign.connection.webhooks',
        defaults: ['_acl' => ['activecampaign_connection:read']],
        methods: ['GET'],
    )]
    public function status(string $connectionId, Context $context): JsonResponse
    {
        if (!Uuid::isValid($connectionId)) {
            return self::error('Invalid connection id.', Response::HTTP_BAD_REQUEST);
        }
        $connection = $this->resolver->get(strtolower($connectionId), $context);
        if ($connection === null) {
            return self::error('Connection not found.', Response::HTTP_NOT_FOUND);
        }
        $baseUrl = $this->urls->baseUrl();

        return new JsonResponse([
            'setup' => $connection->getWebhookSetup() === [] ? null : $connection->getWebhookSetup(),
            'baseUrl' => $baseUrl,
            'baseUrlWarning' => WebhookUrlBuilder::warning($baseUrl),
            'events24h' => $this->inbox->countByStatus($connection->getId(), new \DateTimeImmutable('-24 hours')),
        ]);
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/connection/{connectionId}/webhooks/{action}',
        name: 'api.action.mvx-active-campaign.connection.webhooks.action',
        requirements: ['action' => 'refresh|rotate-token'],
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function run(string $connectionId, string $action, Context $context): JsonResponse
    {
        if (!Uuid::isValid($connectionId)) {
            return self::error('Invalid connection id.', Response::HTTP_BAD_REQUEST);
        }
        $connection = $this->resolver->get(strtolower($connectionId), $context);
        if ($connection === null) {
            return self::error('Connection not found.', Response::HTTP_NOT_FOUND);
        }
        if (!ConnectionResolver::isUsable($connection)) {
            return self::error('The connection is inactive or its credentials cannot be used.', Response::HTTP_CONFLICT);
        }

        try {
            if ($action === 'rotate-token') {
                $this->tokens->rotate($connection->getId());
            }
            $this->registrar->refresh($this->clients->forConnection($connection->getId()), $connection);
        } catch (ActiveCampaignApiException|ConnectionUnavailableException $e) {
            return self::error($e->getMessage(), Response::HTTP_BAD_GATEWAY);
        }

        return $this->status($connection->getId(), $context);
    }

    private static function error(string $detail, int $status): JsonResponse
    {
        return new JsonResponse(['errors' => [['detail' => $detail]]], $status);
    }
}
