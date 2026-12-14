<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Config;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Read access to the module flags and diagnostic settings. Values set for a sales channel
 * override the global value; without a channel value the global value is used.
 */
final readonly class ModuleConfig
{
    public function __construct(
        private SystemConfigService $systemConfig,
    ) {
    }

    public function isEnabled(Module $module, ?string $salesChannelId = null): bool
    {
        return $this->systemConfig->getBool($module->configKey(), $salesChannelId);
    }

    /**
     * @return list<Module>
     */
    public function enabledModules(?string $salesChannelId = null): array
    {
        return array_values(array_filter(
            Module::cases(),
            fn (Module $module): bool => $this->isEnabled($module, $salesChannelId),
        ));
    }

    /**
     * @return array<string, bool> module name => enabled
     */
    public function moduleStates(?string $salesChannelId = null): array
    {
        $states = [];
        foreach (Module::cases() as $module) {
            $states[$module->value] = $this->isEnabled($module, $salesChannelId);
        }

        return $states;
    }

    public function isDebugLogging(): bool
    {
        return $this->systemConfig->getBool(ConfigKey::DEBUG_LOGGING);
    }

    public function isPayloadLogging(): bool
    {
        return $this->systemConfig->getBool(ConfigKey::LOG_PAYLOADS);
    }
}
