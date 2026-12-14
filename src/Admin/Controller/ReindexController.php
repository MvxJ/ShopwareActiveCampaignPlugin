<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Indexer\Reindexer;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class ReindexController
{
    public function __construct(
        private Reindexer $reindexer,
    ) {
    }

    /**
     * Full synchronisation of record types: body `{"types": ["contact", "order", "product"]}`,
     * no types means all. Runs on the message queue.
     */
    #[Route(
        path: '/api/_action/mvx-active-campaign/reindex',
        name: 'api.action.mvx-active-campaign.reindex',
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function reindex(Request $request): JsonResponse
    {
        $types = $request->getPayload()->all()['types'] ?? [];
        $types = \is_array($types) ? array_values($types) : null;
        $names = array_values(array_filter($types ?? [], 'is_string'));
        if ($types === null || \count($names) !== \count($types)) {
            return new JsonResponse(['errors' => [['detail' => 'types must be a list of strings.']]], Response::HTTP_BAD_REQUEST);
        }

        try {
            $indexers = $this->reindexer->reindex($names);
        } catch (\InvalidArgumentException $error) {
            return new JsonResponse(['errors' => [['detail' => $error->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(['indexers' => $indexers], Response::HTTP_ACCEPTED);
    }
}
