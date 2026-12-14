<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Cookie;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * The cookie group "ActiveCampaign" is offered only where it is used: site or event tracking runs
 * for the sales channel.
 */
final readonly class TrackingCookieAvailability
{
    public function __construct(
        private ConnectionModuleGate $gate,
    ) {
    }

    public function isOffered(SalesChannelContext $context): bool
    {
        return $this->gate->isEnabled(Module::SiteTracking, $context->getSalesChannelId(), $context->getContext())
            || $this->gate->isEnabled(Module::EventTracking, $context->getSalesChannelId(), $context->getContext());
    }
}
