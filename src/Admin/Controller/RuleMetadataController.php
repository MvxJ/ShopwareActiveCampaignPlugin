<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataItem;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataKind;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataRefresher;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataStore;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Data of the Rule Builder condition components: connections with the ruleBuilder module, the
 * cached lists and contact scores of a connection and a synchronous refresh of that cache.
 */
#[Route(path: '/api/_action/mvx-active-campaign/rule', defaults: ['_routeScope' => ['api']])]
final readonly class RuleMetadataController
{
    private const KINDS = [RemoteMetadataKind::List, RemoteMetadataKind::Score];

    public function __construct(
        private Connection $db,
        private ConnectionResolver $resolver,
        private RemoteMetadataStore $metadata,
        private RemoteMetadataRefresher $refresher,
    ) {
    }

    #[Route(path: '/connections', name: 'api.action.mvx-active-campaign.rule.connections', defaults: ['_acl' => ['rule:read']], methods: ['GET'])]
    public function connections(): JsonResponse
    {
        $result = [];
        foreach ($this->db->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `activecampaign_connection` WHERE `active` = 1 ORDER BY `name`') as $id) {
            $connection = \is_string($id) ? $this->resolver->get($id, Context::createCLIContext()) : null;
            if ($connection !== null && ConnectionModuleGate::allows($connection, Module::RuleBuilder)) {
                $result[] = ['id' => $connection->getId(), 'name' => $connection->getName()];
            }
        }

        return new JsonResponse(['connections' => $result]);
    }

    #[Route(path: '/{connectionId}/options', name: 'api.action.mvx-active-campaign.rule.options', defaults: ['_acl' => ['rule:read']], methods: ['GET'])]
    public function options(string $connectionId, Request $request): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        if (!$this->exists($connectionId)) {
            return self::error('Unknown connection id.', Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse($this->payload($connectionId, (string) $request->query->get('search', '')));
    }

    #[Route(path: '/{connectionId}/refresh', name: 'api.action.mvx-active-campaign.rule.refresh', defaults: ['_acl' => ['rule:update']], methods: ['POST'])]
    public function refresh(string $connectionId): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        if (!$this->exists($connectionId)) {
            return self::error('Unknown connection id.', Response::HTTP_NOT_FOUND);
        }

        try {
            $this->refresher->refreshConnection($connectionId, self::KINDS);
        } catch (ConnectionUnavailableException $e) {
            return self::error($e->getMessage(), Response::HTTP_CONFLICT, 'CONNECTION_UNAVAILABLE');
        } catch (ActiveCampaignApiException $e) {
            $titles = $e->getErrorTitles();

            return self::error($titles === [] ? $e->getMessage() : implode(' ', $titles), Response::HTTP_UNPROCESSABLE_ENTITY, 'ACTIVECAMPAIGN_ERROR');
        }

        return new JsonResponse($this->payload($connectionId, ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $connectionId, string $search): array
    {
        $items = fn (RemoteMetadataKind $kind): array => array_map(static fn (RemoteMetadataItem $item): array => $item->toArray(), $this->metadata->all($connectionId, $kind, $search));

        return [
            'lists' => $items(RemoteMetadataKind::List),
            'scores' => $items(RemoteMetadataKind::Score),
            'refreshedAt' => $this->metadata->refreshedAt($connectionId, RemoteMetadataKind::Score)?->format(\DATE_ATOM)
                ?? $this->metadata->refreshedAt($connectionId, RemoteMetadataKind::List)?->format(\DATE_ATOM),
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
