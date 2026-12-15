<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;

/**
 * Whether the coupons module runs for a connection: the plugin configuration (kill switch), a
 * usable connection and its module switch. Campaigns belong to a connection, not to a sales channel.
 */
final readonly class CouponModule
{
    public function __construct(
        private ModuleConfig $moduleConfig,
    ) {
    }

    public function isOn(?ConnectionEntity $connection): bool
    {
        return $connection !== null && ConnectionResolver::isUsable($connection)
            && $this->moduleConfig->isEnabled(Module::Coupons) && ConnectionModuleGate::allows($connection, Module::Coupons);
    }
}
