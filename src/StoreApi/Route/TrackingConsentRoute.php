<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Mvx\ActiveCampaign\Form\Embed\EmbedCookie;
use Mvx\ActiveCampaign\Storefront\Cookie\TrackingCookieAvailability;
use Mvx\ActiveCampaign\Tracking\Consent\ContextTrackingConsent;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingCookie;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\Framework\Validation\Exception\ConstraintViolationException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

#[Route(defaults: ['_routeScope' => ['store-api']])]
final class TrackingConsentRoute extends AbstractTrackingConsentRoute
{
    public function __construct(
        private readonly ContextTrackingConsent $consent,
        private readonly TrackingCookieAvailability $availability,
    ) {
    }

    public function getDecorated(): AbstractTrackingConsentRoute
    {
        throw new \BadMethodCallException('TrackingConsentRoute is not decorated.');
    }

    /**
     * The stored decision of the context token and the cookie entries a consent banner should offer.
     */
    #[Route(path: '/store-api/mvx-active-campaign/tracking-consent', name: 'store-api.mvx-active-campaign.tracking-consent.load', methods: ['GET'])]
    public function load(SalesChannelContext $context): TrackingConsentResponse
    {
        return $this->response($this->consent->stored($context), $context);
    }

    /**
     * Body: {granted: bool}. Stored in the context token; server-side events of this token need it.
     */
    #[Route(path: '/store-api/mvx-active-campaign/tracking-consent', name: 'store-api.mvx-active-campaign.tracking-consent.save', methods: ['POST'])]
    public function save(RequestDataBag $data, SalesChannelContext $context): TrackingConsentResponse
    {
        $granted = $data->all()['granted'] ?? null;
        if (!\is_bool($granted)) {
            $violations = new ConstraintViolationList([new ConstraintViolation('granted must be true or false.', null, [], $granted, '/granted', $granted)]);

            throw new ConstraintViolationException($violations, $data->all());
        }
        $this->consent->store($context, $granted);

        return $this->response($granted, $context);
    }

    private function response(bool $granted, SalesChannelContext $context): TrackingConsentResponse
    {
        $cookies = [];
        if ($this->availability->tracking($context)) {
            $cookies[] = ['name' => TrackingCookie::NAME, 'value' => TrackingCookie::VALUE, 'expirationDays' => TrackingCookie::EXPIRATION_DAYS];
        }
        if ($this->availability->forms($context)) {
            $cookies[] = ['name' => EmbedCookie::NAME, 'value' => EmbedCookie::VALUE, 'expirationDays' => EmbedCookie::EXPIRATION_DAYS];
        }

        return new TrackingConsentResponse($granted, $cookies !== [], $cookies);
    }
}
