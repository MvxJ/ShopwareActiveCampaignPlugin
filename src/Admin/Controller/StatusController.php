<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\MvxActiveCampaign;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Plugin\PluginCollection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class StatusController
{
    /**
     * @param EntityRepository<PluginCollection> $pluginRepository
     */
    public function __construct(
        private ModuleConfig $moduleConfig,
        private EntityRepository $pluginRepository,
        private ConnectionResolver $connectionResolver,
        private ConnectionModuleGate $moduleGate,
    ) {
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/status',
        name: 'api.action.mvx-active-campaign.status',
        defaults: ['_acl' => ['system_config:read']],
        methods: ['GET'],
    )]
    public function status(Request $request, Context $context): JsonResponse
    {
        $salesChannelId = $request->query->get('salesChannelId');
        $salesChannelId = \is_string($salesChannelId) && $salesChannelId !== '' ? $salesChannelId : null;

        $status = [
            'version' => $this->pluginVersion($context),
            'modules' => $this->moduleConfig->moduleStates($salesChannelId),
            'businessEvents' => array_map(static fn (BusinessEvent $event): array => [
                'name' => $event->value,
                'group' => $event->group(),
                'enabledByDefault' => $event->isEnabledByDefault(),
            ], BusinessEvent::cases()),
        ];

        if ($salesChannelId !== null) {
            $connection = $this->connectionResolver->forSalesChannel($salesChannelId, $context);
            $status['connection'] = $connection === null ? null : [
                'id' => $connection->getId(),
                'name' => $connection->getName(),
                'status' => $connection->getStatus()->value,
            ];

            $effective = [];
            foreach (Module::cases() as $module) {
                $effective[$module->value] = $this->moduleGate->isEnabled($module, $salesChannelId, $context);
            }
            $status['effectiveModules'] = $effective;
        }

        return new JsonResponse($status);
    }

    private function pluginVersion(Context $context): ?string
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('baseClass', MvxActiveCampaign::class));

        return $this->pluginRepository->search($criteria, $context)->getEntities()->first()?->getVersion();
    }
}
