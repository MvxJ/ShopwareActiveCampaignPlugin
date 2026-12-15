<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Account;

use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentSettingsProvider;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentTexts;
use Mvx\ActiveCampaign\Contact\ChannelConsent\CustomerChannelConsents;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions of the SMS/WhatsApp checkboxes (local data only, memoized per request):
 *
 *  - mvx_active_campaign_channel_consent(context, point): {channels: [{channel, label}], phone} of
 *    the channels offered at registration or checkout (phone: the logged-in customer's billing
 *    number), or null;
 *  - mvx_active_campaign_channel_consents(context): the logged-in customer's consents for the
 *    account page (see CustomerChannelConsents::read()).
 */
final class ChannelConsentTwigExtension extends AbstractExtension implements ResetInterface
{
    /** @var array<string, mixed> */
    private array $memory = [];

    public function __construct(
        private readonly ChannelConsentSettingsProvider $settings,
        private readonly ChannelConsentTexts $texts,
        private readonly CustomerChannelConsents $consents,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('mvx_active_campaign_channel_consent', $this->signup(...)),
            new TwigFunction('mvx_active_campaign_channel_consents', $this->account(...)),
        ];
    }

    /**
     * @return array{channels: list<array{channel: string, label: string}>, phone: ?string}|null
     */
    public function signup(SalesChannelContext $context, string $point): ?array
    {
        $active = $this->settings->forSalesChannel($context->getSalesChannelId(), $context->getContext());
        if ($active === null || !$active['settings']->captures($point)) {
            return null;
        }
        $channels = [];
        foreach ($this->texts->texts($active['settings']) as $channel => $label) {
            $channels[] = ['channel' => $channel, 'label' => $label];
        }
        $address = $context->getCustomer()?->getActiveBillingAddress() ?? $context->getCustomer()?->getDefaultBillingAddress();

        return ['channels' => $channels, 'phone' => $address?->getPhoneNumber()];
    }

    /**
     * @return array<string, mixed>
     */
    public function account(SalesChannelContext $context): array
    {
        $key = 'account|' . $context->getToken();
        if (!\is_array($this->memory[$key] ?? null)) {
            $this->memory[$key] = $this->consents->read($context);
        }

        /** @var array<string, mixed> */
        return $this->memory[$key];
    }

    public function reset(): void
    {
        $this->memory = [];
    }
}
