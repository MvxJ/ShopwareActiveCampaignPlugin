<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Admin\Dashboard\DashboardReader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class DashboardController
{
    public function __construct(
        private DashboardReader $reader,
    ) {
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/dashboard',
        name: 'api.action.mvx-active-campaign.dashboard',
        defaults: ['_acl' => ['activecampaign_connection:read']],
        methods: ['GET'],
    )]
    public function dashboard(): JsonResponse
    {
        return new JsonResponse($this->reader->read(new \DateTimeImmutable()));
    }
}
