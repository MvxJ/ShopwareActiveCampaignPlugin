<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Subscribe;

use Mvx\ActiveCampaign\Ecom\Url\StorefrontUrlResolver;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Storefront base URL of a request (the given URL must be a domain of the sales channel, else the
 * best matching domain) and the confirmation link of the double opt-in e-mail. Headless shops
 * register their frontend as a domain and handle the path with the Store API confirm route.
 */
final readonly class AlertUrlBuilder
{
    public const CONFIRM_PATH = '/mvx-active-campaign/product-alert/confirm/';

    public function __construct(
        private StorefrontUrlResolver $domains,
    ) {
    }

    public function baseUrl(SalesChannelContext $context, ?string $requested): string
    {
        $channelId = $context->getSalesChannelId();
        $domains = $this->domains->load([$channelId]);
        if ($requested === null) {
            return $domains->match($channelId, $context->getLanguageId(), $context->getCurrencyId())['url'] ?? throw ProductAlertException::invalidStorefrontUrl();
        }
        $requested = rtrim($requested, '/');
        foreach ($domains->all($channelId) as $url) {
            if ($url === $requested) {
                return $url;
            }
        }

        throw ProductAlertException::invalidStorefrontUrl();
    }

    public function confirmUrl(string $baseUrl, string $alertId, string $token): string
    {
        return $baseUrl . self::CONFIRM_PATH . $alertId . '/' . rawurlencode($token);
    }
}
