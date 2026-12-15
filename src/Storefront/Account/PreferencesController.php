<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Account;

use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentException;
use Mvx\ActiveCampaign\Contact\Preference\CustomerPreferences;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceException;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceSource;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractChannelConsentRoute;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractCustomerPreferencesRoute;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Framework\Routing\RequestTransformer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Account page with the customer's newsletter topics (list preferences) and SMS/WhatsApp consents.
 * Saving goes through the Store API routes; only lists whose state changed are sent.
 */
#[Route(defaults: ['_routeScope' => ['storefront']])]
final class PreferencesController extends StorefrontController
{
    public const PAGE_ROUTE = 'frontend.account.mvx-active-campaign.preferences.page';

    public function __construct(
        private readonly PreferencesPageLoader $loader,
        private readonly AbstractCustomerPreferencesRoute $route,
        private readonly AbstractChannelConsentRoute $channelConsentRoute,
    ) {
    }

    #[Route(
        path: '/account/mvx-active-campaign/preferences',
        name: self::PAGE_ROUTE,
        defaults: ['_loginRequired' => true, '_noStore' => true],
        methods: ['GET'],
    )]
    public function page(Request $request, SalesChannelContext $context): Response
    {
        return $this->renderStorefront('@MvxActiveCampaign/storefront/page/account/mvx-active-campaign/preferences.html.twig', [
            'page' => $this->loader->load($request, $context),
        ]);
    }

    #[Route(
        path: '/account/mvx-active-campaign/preferences',
        name: 'frontend.account.mvx-active-campaign.preferences.save',
        defaults: ['_loginRequired' => true],
        methods: ['POST'],
    )]
    public function save(Request $request, RequestDataBag $data, SalesChannelContext $context): Response
    {
        $checked = $data->all()['lists'] ?? [];
        $checked = \is_array($checked) ? $checked : [];
        $changes = [];
        $unsubscribeAll = $data->has('unsubscribeAll');
        if (!$unsubscribeAll) {
            foreach ($this->route->load($context)->getPreferences()->lists as $list) {
                $subscribed = isset($checked[$list['listId']]);
                if ($subscribed !== ($list['status'] !== CustomerPreferences::STATUS_UNSUBSCRIBED)) {
                    $changes[] = ['listId' => $list['listId'], 'subscribed' => $subscribed];
                }
            }
            if ($changes === []) {
                return $this->redirectToRoute(self::PAGE_ROUTE);
            }
        }

        $body = ['lists' => $changes, 'unsubscribeAll' => $unsubscribeAll];
        $storefrontUrl = $request->attributes->get(RequestTransformer::STOREFRONT_URL);
        if (\is_string($storefrontUrl) && $storefrontUrl !== '') {
            $body['storefrontUrl'] = $storefrontUrl;
        }
        $request->attributes->set('_mvxActiveCampaignPreferenceSource', PreferenceSource::Account);

        try {
            $pending = $this->route->update(new RequestDataBag($body), $context, $request)->isPending();
            $this->addFlash(self::SUCCESS, $this->trans($pending ? 'mvx-active-campaign.preferences.pending' : 'mvx-active-campaign.preferences.saved'));
        } catch (PreferenceException) {
            $this->addFlash(self::DANGER, $this->trans('mvx-active-campaign.preferences.failed'));
        }

        return $this->redirectToRoute(self::PAGE_ROUTE);
    }

    #[Route(
        path: '/account/mvx-active-campaign/channel-consents',
        name: 'frontend.account.mvx-active-campaign.channel-consents.save',
        defaults: ['_loginRequired' => true],
        methods: ['POST'],
    )]
    public function saveChannelConsents(Request $request, RequestDataBag $data, SalesChannelContext $context): Response
    {
        $checked = $data->all()['channels'] ?? [];
        $checked = \is_array($checked) ? $checked : [];
        $changes = [];
        $phone = $data->get('phone');
        $consents = $this->channelConsentRoute->load($context)->getConsents();
        // a new number renews the ticked consents with that number
        $newPhone = \is_string($phone) && trim($phone) !== '' && trim($phone) !== $consents['phone'];
        foreach ($consents['channels'] as $channel) {
            $granted = isset($checked[$channel['channel']]);
            if ($granted !== ($channel['status'] === 'granted') || ($granted && $newPhone)) {
                $changes[$channel['channel']] = $granted;
            }
        }
        if ($changes === []) {
            return $this->redirectToRoute(self::PAGE_ROUTE);
        }
        $request->attributes->set('_mvxActiveCampaignPreferenceSource', PreferenceSource::Account);

        try {
            $this->channelConsentRoute->update(new RequestDataBag(['channels' => $changes, 'phone' => \is_string($phone) ? $phone : null]), $context, $request);
            $this->addFlash(self::SUCCESS, $this->trans('mvx-active-campaign.channelConsent.saved'));
        } catch (ChannelConsentException $e) {
            $this->addFlash(self::DANGER, $this->trans($e->getErrorCode() === ChannelConsentException::PHONE_INVALID ? 'mvx-active-campaign.channelConsent.error.phone' : 'mvx-active-campaign.preferences.failed'));
        }

        return $this->redirectToRoute(self::PAGE_ROUTE);
    }
}
