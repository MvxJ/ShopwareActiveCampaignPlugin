<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Consent;

use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Default consent: the storefront main request carries the consent cookie. Store API requests have
 * no cookie consent, so they are denied (a header or option for headless shops can be added later).
 */
final readonly class CookieTrackingConsent implements TrackingConsentInterface
{
    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    public function isGranted(): bool
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null) {
            return false;
        }

        $scope = $request->attributes->get(PlatformRequest::ATTRIBUTE_ROUTE_SCOPE);
        if (\is_array($scope) && \in_array('store-api', $scope, true) && !\in_array('storefront', $scope, true)) {
            return false;
        }

        return $request->cookies->get(TrackingCookie::NAME) === TrackingCookie::VALUE;
    }
}
