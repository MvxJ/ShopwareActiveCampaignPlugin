<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Shopware\Core\Framework\Context;

/**
 * Whether product alerts run: the plugin configuration (kill switch), a usable connection and its
 * module switch. Alerts belong to the connection of the sales channel.
 */
final readonly class ProductAlertModule
{
    public function __construct(
        private ModuleConfig $moduleConfig,
        private ConnectionModuleGate $gate,
    ) {
    }

    public function isOn(?ConnectionEntity $connection, ?string $salesChannelId = null): bool
    {
        return $connection !== null && ConnectionResolver::isUsable($connection)
            && $this->moduleConfig->isEnabled(Module::ProductAlerts, $salesChannelId) && ConnectionModuleGate::allows($connection, Module::ProductAlerts);
    }

    public function connectionFor(string $salesChannelId, Context $context): ?ConnectionEntity
    {
        $connection = $this->gate->connectionFor(Module::ProductAlerts, strtolower($salesChannelId), $context);

        return $connection !== null && ConnectionResolver::isUsable($connection) ? $connection : null;
    }

    public function isGloballyEnabled(): bool
    {
        return $this->moduleConfig->isEnabled(Module::ProductAlerts);
    }
}
