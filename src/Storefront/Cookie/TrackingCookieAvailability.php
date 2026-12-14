<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Cookie;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * The cookie group "ActiveCampaign" is offered only where it is used: its tracking entry when site
 * or event tracking runs for the sales channel, its forms entry (embedded forms) when CMS forms do.
 */
final readonly class TrackingCookieAvailability
{
    public function __construct(
        private ConnectionModuleGate $gate,
    ) {
    }

    public function isOffered(SalesChannelContext $context): bool
    {
        return $this->tracking($context) || $this->forms($context);
    }

    public function tracking(SalesChannelContext $context): bool
    {
        return $this->gate->isEnabled(Module::SiteTracking, $context->getSalesChannelId(), $context->getContext())
            || $this->gate->isEnabled(Module::EventTracking, $context->getSalesChannelId(), $context->getContext());
    }

    public function forms(SalesChannelContext $context): bool
    {
        return $this->gate->isEnabled(Module::CmsForms, $context->getSalesChannelId(), $context->getContext());
    }
}
