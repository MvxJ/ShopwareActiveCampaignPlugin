<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Confirm;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Ecom\Url\StorefrontUrlResolver;
use Mvx\ActiveCampaign\Form\FormException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Link of the double opt-in e-mail: the configured template (headless shops, placeholders {id} and
 * {token}) or the storefront confirmation page on the given or the best matching domain.
 */
final readonly class ConfirmUrlBuilder
{
    public const STOREFRONT_PATH = '/mvx-active-campaign/form/confirm/';

    public function __construct(
        private SystemConfigService $config,
        private StorefrontUrlResolver $domains,
    ) {
    }

    /**
     * Checks a requested storefront URL against the domains of the sales channel.
     */
    public function assertStorefrontUrl(?string $storefrontUrl, SalesChannelContext $context): void
    {
        if ($storefrontUrl !== null && $this->baseUrl($context, $storefrontUrl) === null) {
            throw FormException::invalidStorefrontUrl();
        }
    }

    public function build(string $id, string $token, SalesChannelContext $context, ?string $storefrontUrl): string
    {
        $template = trim($this->config->getString(ConfigKey::FORM_CONFIRM_URL, $context->getSalesChannelId()));
        if ($template !== '') {
            return str_replace(['{id}', '{token}'], [rawurlencode($id), rawurlencode($token)], $template);
        }

        $base = $this->baseUrl($context, $storefrontUrl) ?? throw FormException::invalidStorefrontUrl();

        return $base . self::STOREFRONT_PATH . $id . '/' . rawurlencode($token);
    }

    private function baseUrl(SalesChannelContext $context, ?string $requested): ?string
    {
        $channelId = $context->getSalesChannelId();
        $domains = $this->domains->load([$channelId]);
        if ($requested === null) {
            return $domains->match($channelId, $context->getLanguageId())['url'] ?? null;
        }

        $requested = rtrim($requested, '/');
        foreach ($domains->all($channelId) as $url) {
            if ($url === $requested) {
                return $url;
            }
        }

        return null;
    }
}
