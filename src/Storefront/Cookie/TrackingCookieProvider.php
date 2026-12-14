<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Cookie;

use Mvx\ActiveCampaign\Form\Embed\EmbedCookie;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingCookie;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Framework\Cookie\CookieProviderInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Cookie group "ActiveCampaign" for Shopware 6.6 to 6.7.2 (decorates the cookie provider; the
 * interface has no request argument, so the sales channel comes from the main request).
 */
final readonly class TrackingCookieProvider implements CookieProviderInterface
{
    public function __construct(
        private CookieProviderInterface $inner,
        private TrackingCookieAvailability $availability,
        private RequestStack $requestStack,
    ) {
    }

    public function getCookieGroups(): array
    {
        $groups = $this->inner->getCookieGroups();
        $context = $this->requestStack->getMainRequest()?->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_CONTEXT_OBJECT);
        if (!$context instanceof SalesChannelContext) {
            return $groups;
        }

        $entries = [];
        if ($this->availability->tracking($context)) {
            $entries[] = ['snippet_name' => TrackingCookie::SNIPPET_COOKIE_NAME, 'cookie' => TrackingCookie::NAME, 'value' => TrackingCookie::VALUE, 'expiration' => (string) TrackingCookie::EXPIRATION_DAYS];
        }
        if ($this->availability->forms($context)) {
            $entries[] = ['snippet_name' => EmbedCookie::SNIPPET_NAME, 'cookie' => EmbedCookie::NAME, 'value' => EmbedCookie::VALUE, 'expiration' => (string) EmbedCookie::EXPIRATION_DAYS];
        }
        if ($entries === []) {
            return $groups;
        }

        $groups[] = [
            'snippet_name' => TrackingCookie::SNIPPET_GROUP_NAME,
            'snippet_description' => TrackingCookie::SNIPPET_GROUP_DESCRIPTION,
            'entries' => $entries,
        ];

        return $groups;
    }
}
