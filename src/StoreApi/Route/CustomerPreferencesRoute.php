<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Mvx\ActiveCampaign\Contact\Preference\PreferenceException;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceReader;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceSource;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceUpdater;
use Shopware\Core\Framework\RateLimiter\Exception\RateLimitExceededException;
use Shopware\Core\Framework\RateLimiter\RateLimiter;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Preference center for headless shops. Needs a context token with a logged-in customer (guest
 * accounts are refused). Reads local data only; a change is stored, synced through the queue and
 * may start Shopware's newsletter double opt-in.
 */
#[Route(defaults: ['_routeScope' => ['store-api'], '_loginRequired' => true])]
final class CustomerPreferencesRoute extends AbstractCustomerPreferencesRoute
{
    public const RATE_LIMIT = 'mvx_active_campaign_preferences';

    public function __construct(
        private readonly PreferenceReader $reader,
        private readonly PreferenceUpdater $updater,
        private readonly RateLimiter $rateLimiter,
    ) {
    }

    public function getDecorated(): AbstractCustomerPreferencesRoute
    {
        throw new \BadMethodCallException('CustomerPreferencesRoute is not decorated.');
    }

    /**
     * Lists the customer can manage (label and description in the context language) with their
     * status (subscribed, unsubscribed, pending_confirmation), the newsletter status and whether a
     * subscription needs the double opt-in.
     */
    #[Route(path: '/store-api/mvx-active-campaign/preferences', name: 'store-api.mvx-active-campaign.preferences.load', methods: ['GET'])]
    public function load(SalesChannelContext $context): CustomerPreferencesResponse
    {
        return new CustomerPreferencesResponse($this->reader->read($context));
    }

    /**
     * Body: {lists: [{listId, subscribed: bool}], unsubscribeAll?: bool, storefrontUrl?: string}.
     * 400 for a list the customer cannot manage, 404 without manageable lists, 429 rate limit.
     */
    #[Route(path: '/store-api/mvx-active-campaign/preferences', name: 'store-api.mvx-active-campaign.preferences.update', methods: ['PATCH'])]
    public function update(RequestDataBag $data, SalesChannelContext $context, Request $request): CustomerPreferencesResponse
    {
        $body = $data->all();
        $changes = self::changes($body['lists'] ?? []);
        $unsubscribeAll = $body['unsubscribeAll'] ?? false;
        if (!\is_bool($unsubscribeAll)) {
            throw PreferenceException::invalidBody('unsubscribeAll must be true or false.');
        }
        $storefrontUrl = \is_string($body['storefrontUrl'] ?? null) && $body['storefrontUrl'] !== '' ? $body['storefrontUrl'] : null;

        try {
            $this->rateLimiter->ensureAccepted(self::RATE_LIMIT, 'customer-' . $context->getCustomerId());
        } catch (RateLimitExceededException $e) {
            throw PreferenceException::tooManyRequests($e->getWaitTime());
        }

        $source = $request->attributes->get('_mvxActiveCampaignPreferenceSource');
        $pending = $this->updater->update(
            $context,
            $changes,
            $unsubscribeAll,
            $source instanceof PreferenceSource ? $source : PreferenceSource::StoreApi,
            $storefrontUrl,
            $request->getClientIp(),
        );

        return new CustomerPreferencesResponse($this->reader->read($context), $pending);
    }

    /**
     * @return array<string, bool>
     */
    private static function changes(mixed $lists): array
    {
        if (!\is_array($lists)) {
            throw PreferenceException::invalidBody('lists must be a list of {listId, subscribed}.');
        }
        $changes = [];
        foreach ($lists as $entry) {
            $listId = \is_array($entry) ? ($entry['listId'] ?? null) : null;
            $subscribed = \is_array($entry) ? ($entry['subscribed'] ?? null) : null;
            if (!(\is_string($listId) || \is_int($listId)) || (string) $listId === '' || !\is_bool($subscribed)) {
                throw PreferenceException::invalidBody('lists must be a list of {listId, subscribed}.');
            }
            $changes[(string) $listId] = $subscribed;
        }

        return $changes;
    }
}
