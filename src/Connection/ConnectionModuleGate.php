<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection;

use Mvx\ActiveCampaign\Api\ConnectionTest\AccountFeature;
use Mvx\ActiveCampaign\Api\ConnectionTest\FeatureAvailability;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Shopware\Core\Framework\Context;

/**
 * Decides whether a module runs for a sales channel. Every sync use case asks this gate instead of
 * ModuleConfig directly. A module is enabled when
 *
 *  - the plugin configuration enables it (global kill switch, optionally overridden per channel),
 *  - the channel has a usable connection (active, with API key) whose module switch is on, and
 *  - the account plan offers the required feature (an unknown availability counts as available).
 */
final readonly class ConnectionModuleGate
{
    public function __construct(
        private ModuleConfig $moduleConfig,
        private ConnectionResolver $resolver,
    ) {
    }

    public function isEnabled(Module $module, string $salesChannelId, Context $context): bool
    {
        return $this->connectionFor($module, $salesChannelId, $context) !== null;
    }

    /**
     * The connection to use for the module in the sales channel, or null when the module is off.
     */
    public function connectionFor(Module $module, string $salesChannelId, Context $context): ?ConnectionEntity
    {
        if (!$this->moduleConfig->isEnabled($module, $salesChannelId)) {
            return null;
        }

        $connection = $this->resolver->forSalesChannel($salesChannelId, $context);
        if ($connection === null || !self::allows($connection, $module)) {
            return null;
        }

        return $connection;
    }

    /**
     * Connection-level part of the decision (switch and plan feature), without the configuration.
     */
    public static function allows(ConnectionEntity $connection, Module $module): bool
    {
        if (!$connection->isModuleToggled($module)) {
            return false;
        }

        $feature = self::requiredFeature($module);

        return $feature === null || $connection->feature($feature) !== FeatureAvailability::Unavailable;
    }

    public static function requiredFeature(Module $module): ?AccountFeature
    {
        return match ($module) {
            Module::DeepData, Module::ProductCatalog, Module::AbandonedCart => AccountFeature::DeepData,
            Module::CustomObjects => AccountFeature::CustomObjects,
            Module::Crm => AccountFeature::Crm,
            default => null,
        };
    }
}
