<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Resync\ConnectionResyncer;
use Mvx\ActiveCampaign\Sync\Resync\ResyncTrigger;
use Mvx\ActiveCampaign\Sync\Resync\SyncRunStore;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Per-connection resync runs (per remote type and sales channel) and their progress.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class ResyncController
{
    public function __construct(
        private ConnectionResyncer $resyncer,
        private SyncRunStore $runs,
        private ConnectionResolver $resolver,
    ) {
    }

    /**
     * Body: `{"connectionId": "...", "salesChannelId": null, "types": ["contact"], "force": false, "trigger": "manual"}`.
     */
    #[Route(
        path: '/api/_action/mvx-active-campaign/resync',
        name: 'api.action.mvx-active-campaign.resync',
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function start(Request $request, Context $context): JsonResponse
    {
        $connectionId = $request->request->get('connectionId');
        $salesChannelId = $request->request->get('salesChannelId');
        if (!\is_string($connectionId) || !Uuid::isValid($connectionId)
            || ($salesChannelId !== null && (!\is_string($salesChannelId) || !Uuid::isValid($salesChannelId)))) {
            return self::error('Invalid connection or sales channel id.', Response::HTTP_BAD_REQUEST);
        }
        if ($this->resolver->get(strtolower($connectionId), $context) === null) {
            return self::error('Connection not found.', Response::HTTP_NOT_FOUND);
        }

        $types = [];
        foreach ((array) ($request->request->all()['types'] ?? []) as $type) {
            $remoteType = \is_string($type) ? RemoteType::tryFrom($type) : null;
            if ($remoteType === null) {
                return self::error('Unknown remote type.', Response::HTTP_BAD_REQUEST);
            }
            $types[] = $remoteType;
        }
        $trigger = $request->request->get('trigger') === ResyncTrigger::Setup->value ? ResyncTrigger::Setup : ResyncTrigger::Manual;

        $runId = $this->resyncer->start($connectionId, $salesChannelId, $types, $request->request->getBoolean('force'), $trigger);

        return new JsonResponse(['run' => $runId === null ? null : $this->runs->find($runId)]);
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/resync/{connectionId}',
        name: 'api.action.mvx-active-campaign.resync.list',
        defaults: ['_acl' => ['activecampaign_connection:read']],
        methods: ['GET'],
    )]
    public function list(string $connectionId): JsonResponse
    {
        if (!Uuid::isValid($connectionId)) {
            return self::error('Invalid connection id.', Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(['runs' => $this->runs->latest(strtolower($connectionId))]);
    }

    private static function error(string $detail, int $status): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => (string) $status, 'detail' => $detail]]], $status);
    }
}
