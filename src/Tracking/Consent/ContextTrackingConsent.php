<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Consent;

use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextPersister;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Headless consent: Store API requests carry no cookie, so a headless frontend stores the visitor's
 * decision in the context token (POST /store-api/mvx-active-campaign/tracking-consent). Storefront
 * requests use the cookie (CookieTrackingConsent). A header was not used: Shopware's CORS allow list
 * drops unknown headers of cross-origin requests.
 */
final readonly class ContextTrackingConsent implements TrackingConsentInterface
{
    public const PAYLOAD_KEY = 'mvxActiveCampaignTrackingConsent';

    public function __construct(
        private CookieTrackingConsent $cookie,
        private RequestStack $requestStack,
        private SalesChannelContextPersister $persister,
    ) {
    }

    public function isGranted(): bool
    {
        $request = $this->requestStack->getMainRequest();
        $scope = $request?->attributes->get(PlatformRequest::ATTRIBUTE_ROUTE_SCOPE);
        if ($request === null || !\is_array($scope) || !\in_array('store-api', $scope, true) || \in_array('storefront', $scope, true)) {
            return $this->cookie->isGranted();
        }
        $context = $request->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_CONTEXT_OBJECT);

        return $context instanceof SalesChannelContext && $this->stored($context);
    }

    public function stored(SalesChannelContext $context): bool
    {
        $payload = $this->persister->load($context->getToken(), $context->getSalesChannelId(), $context->getCustomer()?->getId());

        return ($payload[self::PAYLOAD_KEY] ?? false) === true;
    }

    public function store(SalesChannelContext $context, bool $granted): void
    {
        $this->persister->save($context->getToken(), [self::PAYLOAD_KEY => $granted], $context->getSalesChannelId(), $context->getCustomer()?->getId());
    }
}
