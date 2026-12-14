<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Log\LogCategory;
use Mvx\ActiveCampaign\Sync\Engine\FailedSyncRetrier;
use Mvx\ActiveCampaign\Sync\Payload\BuiltPayload;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Single sync records of the administration grid: detail with the payload as it would be built now
 * (sent payloads are not stored), retry and resend.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class SyncStateController
{
    public const MAX_IDS = 500;

    public function __construct(
        private SyncStateStore $store,
        private FailedSyncRetrier $retrier,
        private RecordChangeProcessor $processor,
        private PayloadFactory $payloadFactory,
        private ConnectionResolver $resolver,
        private Redactor $redactor,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/sync-state/{id}',
        name: 'api.action.mvx-active-campaign.sync-state.detail',
        requirements: ['id' => '[0-9a-fA-F]{32}'],
        defaults: ['_acl' => ['activecampaign_sync_state:read']],
        methods: ['GET'],
    )]
    public function detail(string $id): JsonResponse
    {
        $record = $this->store->findByIds([strtolower($id)])[0] ?? null;
        if ($record === null) {
            return self::error('Sync record not found.', Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse([
            'id' => $record->id,
            'entityName' => $record->entity->value,
            'entityId' => $record->entityId,
            'connectionId' => $record->connectionId,
            'remoteType' => $record->remoteType->value,
            'remoteId' => $record->remoteId,
            'remoteRefs' => $record->remoteRefs,
            'status' => $record->status->value,
            'attempts' => $record->attempts,
            'lastErrorCode' => $record->lastErrorCode,
            'lastError' => $record->lastError,
            'nextAttemptAt' => $record->nextAttemptAt?->format(\DATE_ATOM),
            'syncedAt' => $record->syncedAt?->format(\DATE_ATOM),
            'currentPayload' => $this->currentPayload($record),
        ]);
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/sync-state/retry',
        name: 'api.action.mvx-active-campaign.sync-state.retry',
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function retry(Request $request): JsonResponse
    {
        $ids = self::ids($request);
        if (\is_string($ids)) {
            return self::error($ids, Response::HTTP_BAD_REQUEST);
        }

        $requeued = $this->retrier->retryIds($ids, new \DateTimeImmutable());
        $this->audit('sync_retry', \count($ids), $requeued);

        return new JsonResponse(['requeued' => $requeued]);
    }

    /**
     * Forgets the sent payload of the records and processes them again, so they are sent even when
     * nothing changed.
     */
    #[Route(
        path: '/api/_action/mvx-active-campaign/sync-state/reset',
        name: 'api.action.mvx-active-campaign.sync-state.reset',
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function reset(Request $request): JsonResponse
    {
        $ids = self::ids($request);
        if (\is_string($ids)) {
            return self::error($ids, Response::HTTP_BAD_REQUEST);
        }

        $groups = [];
        foreach ($this->store->findByIds($ids) as $record) {
            $groups[$record->connectionId . '|' . $record->entity->value . '|' . $record->remoteType->value][] = $record;
        }

        $queued = 0;
        foreach ($groups as $records) {
            $first = $records[0];
            $entityIds = array_map(static fn (SyncStateRecord $record): string => $record->entityId, $records);
            $this->store->resetEntities($first->entity, $entityIds, $first->connectionId, [$first->remoteType]);
            $queued += $this->processor->process($first->entity, $entityIds, Lane::Live, [$first->remoteType])->enqueued;
        }
        $this->audit('sync_reset', \count($ids), $queued);

        return new JsonResponse(['queued' => $queued]);
    }

    /**
     * @return array{payload: array<mixed>|null, skipReason: string|null, error: string|null}
     */
    private function currentPayload(SyncStateRecord $record): array
    {
        $connection = $this->resolver->get($record->connectionId, Context::createCLIContext());
        if ($connection === null) {
            return ['payload' => null, 'skipReason' => SkipReason::CONNECTION_INACTIVE, 'error' => null];
        }

        try {
            $result = $this->payloadFactory->build($record->entity, $record->remoteType, [$record->entityId], $connection, Context::createCLIContext())[$record->entityId] ?? null;
        } catch (\Throwable $error) {
            return ['payload' => null, 'skipReason' => null, 'error' => $this->redactor->redactString($error->getMessage())];
        }

        $payload = $result instanceof BuiltPayload ? $this->redactor->redact($result->payload) : null;

        return [
            'payload' => \is_array($payload) ? $payload : null,
            'skipReason' => $result instanceof SkipReason ? $result->code : ($result === null ? 'gone' : null),
            'error' => null,
        ];
    }

    private function audit(string $code, int $requested, int $done): void
    {
        $this->logger->info('ActiveCampaign sync records ' . ($code === 'sync_retry' ? 'retried' : 'resent') . ' from the administration', [
            'audit' => true,
            'category' => LogCategory::Admin->value,
            'code' => $code,
            'requested' => $requested,
            'queued' => $done,
        ]);
    }

    /**
     * @return list<string>|string ids or an error message
     */
    private static function ids(Request $request): array|string
    {
        $ids = $request->request->all()['ids'] ?? null;
        if (!\is_array($ids) || $ids === []) {
            return 'Expected a non-empty list "ids".';
        }
        if (\count($ids) > self::MAX_IDS) {
            return 'At most ' . self::MAX_IDS . ' ids per call.';
        }
        $valid = [];
        foreach ($ids as $id) {
            if (!\is_string($id) || !Uuid::isValid($id)) {
                return 'Invalid id.';
            }
            $valid[] = strtolower($id);
        }

        return array_values(array_unique($valid));
    }

    private static function error(string $detail, int $status): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => (string) $status, 'detail' => $detail]]], $status);
    }
}
