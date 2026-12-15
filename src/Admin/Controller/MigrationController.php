<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\IntegrationMigration\Export\MigrationReportExporter;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationException;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationManager;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItemStore;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationMode;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRun;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRunStore;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Migration from another integration: detection, dry run, report (paged, CSV and JSON export),
 * apply after a confirmation, progress and resume.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class MigrationController
{
    private const PREFIX = '/api/_action/mvx-active-campaign/migration/{connectionId}';

    public function __construct(
        private MigrationManager $manager,
        private MigrationRunStore $runs,
        private MigrationItemStore $items,
        private MigrationReportExporter $exporter,
    ) {
    }

    #[Route(path: self::PREFIX . '/detect', name: 'api.action.mvx-active-campaign.migration.detect', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function detect(string $connectionId): JsonResponse
    {
        return $this->handle($connectionId, fn (): array => ['detected' => $this->manager->detect($connectionId)]);
    }

    /**
     * Body: `{"mode": "adopt", "legacyConnectionId": 12, "fields": [3, 4], "startSync": true}`.
     */
    #[Route(path: self::PREFIX . '/dry-run', name: 'api.action.mvx-active-campaign.migration.dry-run', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function dryRun(string $connectionId, Request $request): JsonResponse
    {
        $mode = MigrationMode::tryFrom((string) $request->request->get('mode', ''));
        if ($mode === null) {
            return self::error('invalid_mode', 'Unknown migration mode.', Response::HTTP_BAD_REQUEST);
        }
        $legacy = $request->request->get('legacyConnectionId');
        $fields = $request->request->all()['fields'] ?? null;

        return $this->handle($connectionId, fn (): array => ['run' => $this->view($this->manager->startDryRun(
            $connectionId,
            $mode,
            is_numeric($legacy) ? (int) $legacy : null,
            \is_array($fields) ? array_values(array_map('intval', array_filter($fields, 'is_numeric'))) : null,
            $request->request->getBoolean('startSync', true),
        ))]);
    }

    /**
     * Body: `{"confirm": true, "startSync": true}`; only a finished dry run younger than 24 hours.
     */
    #[Route(path: self::PREFIX . '/runs/{runId}/apply', name: 'api.action.mvx-active-campaign.migration.apply', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function apply(string $connectionId, string $runId, Request $request): JsonResponse
    {
        if ($request->request->getBoolean('confirm') !== true) {
            return self::error('confirmation_required', 'Confirm the migration.', Response::HTTP_BAD_REQUEST);
        }
        $startSync = $request->request->has('startSync') ? $request->request->getBoolean('startSync') : null;

        return $this->handle($connectionId, fn (): array => ['run' => $this->view($this->manager->apply($connectionId, $runId, $startSync))]);
    }

    #[Route(path: self::PREFIX . '/runs/{runId}/resume', name: 'api.action.mvx-active-campaign.migration.resume', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function resume(string $connectionId, string $runId): JsonResponse
    {
        return $this->handle($connectionId, fn (): array => ['run' => $this->view($this->manager->resume($connectionId, $runId))]);
    }

    #[Route(path: self::PREFIX . '/runs', name: 'api.action.mvx-active-campaign.migration.runs', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function runs(string $connectionId): JsonResponse
    {
        return $this->handle($connectionId, fn (): array => ['runs' => array_map($this->view(...), $this->runs->latest(strtolower($connectionId)))]);
    }

    #[Route(path: self::PREFIX . '/runs/{runId}', name: 'api.action.mvx-active-campaign.migration.run', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function run(string $connectionId, string $runId): JsonResponse
    {
        return $this->handle($connectionId, fn (): array => ['run' => $this->view($this->manager->run($connectionId, $runId))]);
    }

    /**
     * Query: kind, outcome, page, limit (at most 500).
     */
    #[Route(path: self::PREFIX . '/runs/{runId}/items', name: 'api.action.mvx-active-campaign.migration.items', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function items(string $connectionId, string $runId, Request $request): JsonResponse
    {
        $kind = $request->query->get('kind');
        $outcome = $request->query->get('outcome');
        $limit = max(1, min(500, $request->query->getInt('limit', 25)));
        $page = max(1, $request->query->getInt('page', 1));

        return $this->handle($connectionId, function () use ($connectionId, $runId, $kind, $outcome, $limit, $page): array {
            $run = $this->manager->run($connectionId, $runId);

            return $this->items->page($run->id, \is_string($kind) && $kind !== '' ? $kind : null, \is_string($outcome) && $outcome !== '' ? $outcome : null, $limit, ($page - 1) * $limit);
        });
    }

    #[Route(path: self::PREFIX . '/runs/{runId}/export.{format}', name: 'api.action.mvx-active-campaign.migration.export', requirements: ['format' => 'csv|json'], defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function export(string $connectionId, string $runId, string $format): Response
    {
        if (!Uuid::isValid($connectionId)) {
            return self::error('invalid_id', 'Invalid connection id.', Response::HTTP_BAD_REQUEST);
        }
        try {
            $run = $this->manager->run($connectionId, $runId);
        } catch (MigrationException $error) {
            return self::error($error->errorCode, $error->getMessage(), Response::HTTP_NOT_FOUND);
        }
        $chunks = $format === 'csv' ? $this->exporter->csv($run) : $this->exporter->json($run);
        $response = new StreamedResponse(static function () use ($chunks): void {
            foreach ($chunks as $chunk) {
                echo $chunk;
                flush();
            }
        });
        $response->headers->set('Content-Type', $format === 'csv' ? 'text/csv; charset=utf-8' : 'application/json');
        $response->headers->set('Content-Disposition', \sprintf('attachment; filename="activecampaign-migration-%s.%s"', $run->id, $format));

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function view(MigrationRun $run): array
    {
        return $run->toArray() + ['report' => $this->items->counts($run->id)];
    }

    /**
     * @param \Closure(): array<string, mixed> $action
     */
    private function handle(string $connectionId, \Closure $action): JsonResponse
    {
        if (!Uuid::isValid($connectionId)) {
            return self::error('invalid_id', 'Invalid connection id.', Response::HTTP_BAD_REQUEST);
        }
        try {
            return new JsonResponse($action());
        } catch (MigrationException $error) {
            $status = match ($error->errorCode) {
                'connection_not_found', 'run_not_found' => Response::HTTP_NOT_FOUND,
                'run_active', 'resync_active' => Response::HTTP_CONFLICT,
                default => Response::HTTP_BAD_REQUEST,
            };

            return self::error($error->errorCode, $error->getMessage(), $status);
        } catch (ActiveCampaignApiException $error) {
            return self::error('activecampaign_error', $error->getMessage(), Response::HTTP_BAD_GATEWAY);
        }
    }

    private static function error(string $code, string $detail, int $status): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => (string) $status, 'code' => $code, 'detail' => $detail]]], $status);
    }
}
