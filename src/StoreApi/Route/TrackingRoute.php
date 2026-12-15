<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingConsentInterface;
use Mvx\ActiveCampaign\Tracking\Event\CustomEventTracker;
use Shopware\Core\Framework\RateLimiter\Exception\RateLimitExceededException;
use Shopware\Core\Framework\RateLimiter\RateLimiter;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Headless counterparts of the storefront beacon. Consent is the decision stored in the context
 * token (POST /store-api/mvx-active-campaign/tracking-consent).
 */
#[Route(defaults: ['_routeScope' => ['store-api']])]
final class TrackingRoute extends AbstractTrackingRoute
{
    public const RATE_LIMIT = 'mvx_active_campaign_track_event';

    public function __construct(
        private readonly CustomEventTracker $customEvents,
        private readonly ConnectionModuleGate $gate,
        private readonly TrackingConsentInterface $consent,
        private readonly RateLimiter $rateLimiter,
    ) {
    }

    public function getDecorated(): AbstractTrackingRoute
    {
        throw new \BadMethodCallException('TrackingRoute is not decorated.');
    }

    /**
     * Body: {name, data?}. A custom event of the connection's allowlist for the logged-in customer
     * with tracking consent; {tracked: false} otherwise. 30 events per minute and customer.
     */
    #[Route(path: '/store-api/mvx-active-campaign/track-event', name: 'store-api.mvx-active-campaign.track-event', methods: ['POST'])]
    public function event(RequestDataBag $data, SalesChannelContext $context): TrackingResponse
    {
        $tracked = $this->customEvents->track($context, $data->get('name'), $data->get('data'), function () use ($context): bool {
            try {
                $this->rateLimiter->ensureAccepted(self::RATE_LIMIT, 'customer-' . $context->getCustomerId());

                return true;
            } catch (RateLimitExceededException) {
                return false;
            }
        });

        return new TrackingResponse(['tracked' => $tracked]);
    }

    /**
     * Site tracking account id and, with consent and the connection option identifyVisitors, the
     * logged-in customer's e-mail for prism's setEmail.
     */
    #[Route(path: '/store-api/mvx-active-campaign/tracking/identity', name: 'store-api.mvx-active-campaign.tracking.identity', methods: ['GET'])]
    public function identity(SalesChannelContext $context): TrackingResponse
    {
        $connection = $this->gate->connectionFor(Module::SiteTracking, $context->getSalesChannelId(), $context->getContext());
        $accountId = $connection?->getSiteTrackingAccountId();
        $customer = $context->getCustomer();
        $identify = $connection !== null && $accountId !== null && $customer !== null && $connection->getPersonalData()->identifyVisitors && $this->consent->isGranted();

        return new TrackingResponse([
            'siteTracking' => $accountId !== null,
            'trackingAccountId' => $accountId,
            'email' => $identify ? $customer->getEmail() : null,
        ]);
    }
}
