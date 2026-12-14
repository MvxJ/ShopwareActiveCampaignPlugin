<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Tracking\Setup\TrackingSetupTrigger;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class TrackingSetupController
{
    public function __construct(
        private TrackingSetupTrigger $trigger,
    ) {
    }

    /**
     * Queues the tracking setup (site and event tracking on, domains, event names) of a connection
     * with site or event tracking; the result appears in the connection's trackingSetup.
     */
    #[Route(
        path: '/api/_action/mvx-active-campaign/connection/{connectionId}/tracking-setup',
        name: 'api.action.mvx-active-campaign.connection.tracking-setup',
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function run(string $connectionId, Context $context): JsonResponse
    {
        if (!Uuid::isValid($connectionId)) {
            return new JsonResponse(['errors' => [['detail' => 'Invalid connection id.']]], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(['queued' => $this->trigger->queue([strtolower($connectionId)], $context) > 0], Response::HTTP_ACCEPTED);
    }
}
