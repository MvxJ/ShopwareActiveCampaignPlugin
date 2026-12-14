<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Ecom\Product\CatalogSettingsProvider;
use Mvx\ActiveCampaign\Indexer\Reindexer;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class ReindexController
{
    public function __construct(
        private Reindexer $reindexer,
        private CatalogSettingsProvider $catalogSettings,
    ) {
    }

    /**
     * Full synchronisation of record types: body `{"types": ["contact", "order", "product"]}`,
     * no types means all. Runs on the message queue. With `connectionId`, a product resync also
     * clears the catalog resync prompt of that connection.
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

        $connectionId = $request->getPayload()->all()['connectionId'] ?? null;
        if (\is_string($connectionId) && Uuid::isValid($connectionId) && ($names === [] || \in_array('product', $names, true))) {
            $this->catalogSettings->clearChanged(strtolower($connectionId));
        }

        return new JsonResponse(['indexers' => $indexers], Response::HTTP_ACCEPTED);
    }
}
