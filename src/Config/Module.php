<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Config;

/**
 * Feature modules of the plugin. Every module has a global on/off flag in the plugin configuration
 * that acts as a kill switch; later tasks combine it with per-connection settings.
 */
enum Module: string
{
    case Contacts = 'contacts';
    case DeepData = 'deepData';
    case ProductCatalog = 'productCatalog';
    case AbandonedCart = 'abandonedCart';
    case Crm = 'crm';
    case CustomObjects = 'customObjects';
    case SiteTracking = 'siteTracking';
    case EventTracking = 'eventTracking';
    case Webhooks = 'webhooks';
    case CmsForms = 'cmsForms';
    case FlowBuilder = 'flowBuilder';
    case RuleBuilder = 'ruleBuilder';
    case Coupons = 'coupons';
    case ProductAlerts = 'productAlerts';

    public function configKey(): string
    {
        return ConfigKey::PREFIX . $this->value;
    }

    public function isEnabledByDefault(): bool
    {
        return match ($this) {
            self::Contacts => true,
            default => false,
        };
    }
}
