<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentException;
use Mvx\ActiveCampaign\Contact\ChannelConsent\CustomerChannelConsents;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceSource;
use Shopware\Core\Framework\RateLimiter\Exception\RateLimitExceededException;
use Shopware\Core\Framework\RateLimiter\RateLimiter;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * SMS and WhatsApp consents for headless shops. Needs a context token with a logged-in customer
 * (guest accounts are refused). A change is stored with its proof and synced through the queue.
 */
#[Route(defaults: ['_routeScope' => ['store-api'], '_loginRequired' => true])]
final class ChannelConsentRoute extends AbstractChannelConsentRoute
{
    public function __construct(
        private readonly CustomerChannelConsents $consents,
        private readonly RateLimiter $rateLimiter,
    ) {
    }

    public function getDecorated(): AbstractChannelConsentRoute
    {
        throw new \BadMethodCallException('ChannelConsentRoute is not decorated.');
    }

    /**
     * Offered channels with the checkbox text, status (granted, withdrawn, none) and the phone.
     */
    #[Route(path: '/store-api/mvx-active-campaign/channel-consents', name: 'store-api.mvx-active-campaign.channel-consents.load', methods: ['GET'])]
    public function load(SalesChannelContext $context): ChannelConsentResponse
    {
        return new ChannelConsentResponse($this->consents->read($context));
    }

    /**
     * Body: {channels: {sms?: bool, whatsapp?: bool}, phone?: string}. 400 for a channel that is not
     * offered or a phone that cannot be converted to E.164 (MVX_AC_PHONE_INVALID), 404 when the
     * consents are not offered, 429 rate limit.
     */
    #[Route(path: '/store-api/mvx-active-campaign/channel-consents', name: 'store-api.mvx-active-campaign.channel-consents.update', methods: ['PATCH'])]
    public function update(RequestDataBag $data, SalesChannelContext $context, Request $request): ChannelConsentResponse
    {
        $body = $data->all();
        $channels = $body['channels'] ?? null;
        if (!\is_array($channels) || $channels === []) {
            throw ChannelConsentException::invalidBody('channels must be an object of channel => true|false.');
        }
        $changes = [];
        foreach ($channels as $channel => $granted) {
            if (!\is_bool($granted)) {
                throw ChannelConsentException::invalidBody('channels must be an object of channel => true|false.');
            }
            $changes[(string) $channel] = $granted;
        }
        $phone = $body['phone'] ?? null;
        if ($phone !== null && !\is_string($phone)) {
            throw ChannelConsentException::invalidBody('phone must be a string.');
        }

        try {
            $this->rateLimiter->ensureAccepted(CustomerPreferencesRoute::RATE_LIMIT, 'customer-' . $context->getCustomerId());
        } catch (RateLimitExceededException $e) {
            throw ChannelConsentException::tooManyRequests($e->getWaitTime());
        }

        $source = $request->attributes->get('_mvxActiveCampaignPreferenceSource');
        $this->consents->update(
            $context,
            $changes,
            $phone === null || trim($phone) === '' ? null : mb_substr(trim($phone), 0, 64),
            ($source instanceof PreferenceSource ? $source : PreferenceSource::StoreApi)->value,
            $request->getClientIp(),
        );

        return new ChannelConsentResponse($this->consents->read($context));
    }
}
