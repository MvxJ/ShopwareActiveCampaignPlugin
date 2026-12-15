<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Health\HealthChecker;
use Mvx\ActiveCampaign\Health\HealthLevel;
use Mvx\ActiveCampaign\Health\HealthThresholds;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Health check for uptime monitors (an integration with activecampaign_connection:read): the report
 * of mvx-active-campaign:health as JSON, HTTP 503 when it is CRITICAL.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class HealthController
{
    public function __construct(
        private HealthChecker $checker,
        private ClockInterface $clock,
    ) {
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/health',
        name: 'api.action.mvx-active-campaign.health',
        defaults: ['_acl' => ['activecampaign_connection:read']],
        methods: ['GET'],
    )]
    public function health(Request $request): JsonResponse
    {
        $maxFailed = self::number($request->query->get('maxFailed'), HealthThresholds::DEFAULT_MAX_FAILED);
        $maxAge = self::number($request->query->get('maxAge'), HealthThresholds::DEFAULT_MAX_AGE_MINUTES);
        $connectionId = $request->query->get('connectionId');
        if ($maxFailed === null || $maxAge === null || ($connectionId !== null && (!\is_string($connectionId) || !Uuid::isValid($connectionId)))) {
            return new JsonResponse(['errors' => [['status' => '400', 'detail' => 'maxFailed and maxAge must be non-negative integers, connectionId a valid id.']]], Response::HTTP_BAD_REQUEST);
        }

        $report = $this->checker->check($maxFailed, $maxAge, \is_string($connectionId) ? $connectionId : null, $this->clock->now());

        return new JsonResponse($report->toArray(), $report->level === HealthLevel::Critical ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_OK);
    }

    private static function number(mixed $value, int $default): ?int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return \is_string($value) && ctype_digit($value) ? (int) $value : null;
    }
}
