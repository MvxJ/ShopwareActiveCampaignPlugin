<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Report\ReportKind;
use Mvx\ActiveCampaign\Report\ReportOverview;
use Mvx\ActiveCampaign\Report\ReportReader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * ActiveCampaign reports of the administration. Every GET route reads the local snapshot or the
 * Shopware orders only; ActiveCampaign is never called inline. Routes with sales figures also
 * require order:read.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class ReportController
{
    private const MAX_RANGE_DAYS = 400;
    private const ID = '[0-9a-fA-F]{32}';

    public function __construct(
        private ReportOverview $overview,
        private ReportReader $reader,
    ) {
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/report/widget',
        name: 'api.action.mvx-active-campaign.report.widget',
        defaults: ['_acl' => ['activecampaign_connection:read', 'order:read']],
        methods: ['GET'],
    )]
    public function widget(): JsonResponse
    {
        return new JsonResponse($this->overview->widget(new \DateTimeImmutable()));
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/report/{connectionId}/summary',
        name: 'api.action.mvx-active-campaign.report.summary',
        requirements: ['connectionId' => self::ID],
        defaults: ['_acl' => ['activecampaign_connection:read']],
        methods: ['GET'],
    )]
    public function summary(string $connectionId): JsonResponse
    {
        $connectionId = strtolower($connectionId);

        return $this->overview->exists($connectionId) ? new JsonResponse($this->overview->summary($connectionId)) : self::notFound();
    }

    /**
     * E-commerce tab: `?from=Y-m-d&to=Y-m-d` (default: the last 30 days).
     */
    #[Route(
        path: '/api/_action/mvx-active-campaign/report/{connectionId}/ecommerce',
        name: 'api.action.mvx-active-campaign.report.ecommerce',
        requirements: ['connectionId' => self::ID],
        defaults: ['_acl' => ['activecampaign_connection:read', 'order:read']],
        methods: ['GET'],
    )]
    public function ecommerce(string $connectionId, Request $request): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        $range = self::range($request);
        if ($range === null) {
            return self::badRange();
        }

        return $this->overview->exists($connectionId) ? new JsonResponse($this->overview->ecommerce($connectionId, ...$range)) : self::notFound();
    }

    /**
     * Campaigns (sent in `?from&to`), automations, goals or conversions of the snapshot.
     */
    #[Route(
        path: '/api/_action/mvx-active-campaign/report/{connectionId}/{kind}',
        name: 'api.action.mvx-active-campaign.report.list',
        requirements: ['connectionId' => self::ID, 'kind' => 'campaign|automation|goal|conversion'],
        defaults: ['_acl' => ['activecampaign_connection:read']],
        methods: ['GET'],
    )]
    public function list(string $connectionId, string $kind, Request $request): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        if (!$this->overview->exists($connectionId)) {
            return self::notFound();
        }
        $kind = ReportKind::from($kind);
        if ($kind !== ReportKind::Campaign) {
            return new JsonResponse(['data' => $this->reader->list($connectionId, $kind)]);
        }
        $range = self::range($request);

        return $range === null ? self::badRange() : new JsonResponse(['data' => $this->reader->campaigns($connectionId, ...$range)]);
    }

    /**
     * Queues a snapshot refresh on the bulk lane (debounced).
     */
    #[Route(
        path: '/api/_action/mvx-active-campaign/report/{connectionId}/refresh',
        name: 'api.action.mvx-active-campaign.report.refresh',
        requirements: ['connectionId' => self::ID],
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function refresh(string $connectionId): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        if (!$this->overview->exists($connectionId)) {
            return self::notFound();
        }

        return new JsonResponse(['queued' => $this->overview->requestRefresh($connectionId, new \DateTimeImmutable())]);
    }

    /**
     * @return array{\DateTimeImmutable, \DateTimeImmutable}|null
     */
    private static function range(Request $request): ?array
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $from = self::day($request->query->get('from'), $today->modify('-29 days'));
        $to = self::day($request->query->get('to'), $today);
        if ($from === null || $to === null || $from > $to || $from->diff($to)->days > self::MAX_RANGE_DAYS) {
            return null;
        }

        return [$from, $to];
    }

    private static function day(mixed $value, \DateTimeImmutable $default): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return $default;
        }
        $date = \is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC')) : false;

        return $date === false ? null : $date;
    }

    private static function notFound(): JsonResponse
    {
        return new JsonResponse(['errors' => [['detail' => 'Unknown connection id.']]], Response::HTTP_NOT_FOUND);
    }

    private static function badRange(): JsonResponse
    {
        return new JsonResponse(['errors' => [['detail' => 'Invalid date range (from, to as Y-m-d, at most 400 days).']]], Response::HTTP_BAD_REQUEST);
    }
}
