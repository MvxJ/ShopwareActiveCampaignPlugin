<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Crm\Metadata\CrmMetadataRefresher;
use Mvx\ActiveCampaign\Crm\Settings\CrmSettingsProvider;
use Mvx\ActiveCampaign\Crm\Setup\DefaultPipelineCreator;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataItem;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataKind;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataStore;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * CRM card of the connection detail and the deal/account targets of the field mapping: cached
 * pipelines, stages, users, task types and custom fields of deals and accounts, a synchronous
 * refresh, and "Create pipeline 'Shopware Orders'" (which also stores the default stage rules).
 */
#[Route(path: '/api/_action/mvx-active-campaign/crm/{connectionId}', defaults: ['_routeScope' => ['api']])]
final readonly class CrmController
{
    public function __construct(
        private Connection $db,
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private RemoteMetadataStore $metadata,
        private CrmMetadataRefresher $refresher,
        private DefaultPipelineCreator $pipelineCreator,
        private CrmSettingsProvider $settings,
    ) {
    }

    #[Route(path: '/metadata', name: 'api.action.mvx-active-campaign.crm.metadata', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function metadata(string $connectionId): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        if (!$this->exists($connectionId)) {
            return self::error('Unknown connection id.', Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse($this->payload($connectionId));
    }

    #[Route(path: '/refresh', name: 'api.action.mvx-active-campaign.crm.refresh', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['POST'])]
    public function refresh(string $connectionId): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        if (!$this->exists($connectionId)) {
            return self::error('Unknown connection id.', Response::HTTP_NOT_FOUND);
        }

        return $this->guarded(function () use ($connectionId): JsonResponse {
            $this->refresher->refreshConnection($connectionId);

            return new JsonResponse($this->payload($connectionId));
        });
    }

    #[Route(path: '/create-pipeline', name: 'api.action.mvx-active-campaign.crm.create-pipeline', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function createPipeline(string $connectionId): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        if (!$this->exists($connectionId)) {
            return self::error('Unknown connection id.', Response::HTTP_NOT_FOUND);
        }

        return $this->guarded(function () use ($connectionId): JsonResponse {
            $currency = $this->db->fetchOne('SELECT `iso_code` FROM `currency` WHERE `id` = ?', [Uuid::fromHexToBytes(Defaults::CURRENCY)]);
            $this->pipelineCreator->create($this->clients->forConnection($connectionId), $connectionId, \is_string($currency) ? $currency : 'EUR');
            $this->refresher->refreshConnection($connectionId);

            return new JsonResponse($this->payload($connectionId));
        });
    }

    /**
     * @param \Closure(): JsonResponse $action
     */
    private function guarded(\Closure $action): JsonResponse
    {
        try {
            return $action();
        } catch (ConnectionUnavailableException $e) {
            return self::error($e->getMessage(), Response::HTTP_CONFLICT, 'CONNECTION_UNAVAILABLE');
        } catch (ActiveCampaignApiException $e) {
            $titles = $e->getErrorTitles();

            return self::error($titles === [] ? $e->getMessage() : implode(' ', $titles), Response::HTTP_UNPROCESSABLE_ENTITY, 'ACTIVECAMPAIGN_ERROR');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $connectionId): array
    {
        $items = fn (RemoteMetadataKind $kind): array => array_map(static fn (RemoteMetadataItem $item): array => $item->toArray(), $this->metadata->all($connectionId, $kind));

        return [
            'pipelines' => $items(RemoteMetadataKind::Pipeline),
            'stages' => $items(RemoteMetadataKind::Stage),
            'users' => $items(RemoteMetadataKind::User),
            'taskTypes' => $items(RemoteMetadataKind::TaskType),
            'dealFields' => $items(RemoteMetadataKind::DealField),
            'accountFields' => $items(RemoteMetadataKind::AccountField),
            'settings' => $this->settings->forConnection($connectionId)->toArray(),
            'refreshedAt' => $this->metadata->refreshedAt($connectionId, RemoteMetadataKind::Pipeline)?->format(\DATE_ATOM),
        ];
    }

    private function exists(string $connectionId): bool
    {
        return Uuid::isValid($connectionId) && $this->resolver->get($connectionId, Context::createCLIContext()) !== null;
    }

    private static function error(string $detail, int $status, string $code = 'INVALID_REQUEST'): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'detail' => $detail]]], $status);
    }
}
