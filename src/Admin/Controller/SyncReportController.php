<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Sync\Engine\FailedSyncRetrier;
use Mvx\ActiveCampaign\Sync\Report\SyncReportReader;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class SyncReportController
{
    public function __construct(
        private SyncReportReader $reader,
        private FailedSyncRetrier $retrier,
    ) {
    }

    /**
     * Sync progress of a connection: `?remoteType=contact&page=1&limit=25`.
     */
    #[Route(
        path: '/api/_action/mvx-active-campaign/sync-report/{connectionId}',
        name: 'api.action.mvx-active-campaign.sync-report',
        defaults: ['_acl' => ['activecampaign_connection:read']],
        methods: ['GET'],
    )]
    public function report(string $connectionId, Request $request): JsonResponse
    {
        $remoteType = RemoteType::tryFrom((string) $request->query->get('remoteType', RemoteType::Contact->value));
        if (!Uuid::isValid($connectionId) || $remoteType === null) {
            return new JsonResponse(['errors' => [['detail' => 'Unknown connection id or remote type.']]], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($this->reader->report(
            strtolower($connectionId),
            $remoteType,
            $request->query->getInt('page', 1),
            $request->query->getInt('limit', 25),
        ));
    }

    /**
     * Queues every failed record of the connection again, including the given-up ones.
     */
    #[Route(
        path: '/api/_action/mvx-active-campaign/sync-report/{connectionId}/retry',
        name: 'api.action.mvx-active-campaign.sync-report.retry',
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function retry(string $connectionId): JsonResponse
    {
        if (!Uuid::isValid($connectionId)) {
            return new JsonResponse(['errors' => [['detail' => 'Unknown connection id.']]], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(['requeued' => $this->retrier->retry(strtolower($connectionId), null, true, new \DateTimeImmutable())]);
    }
}
