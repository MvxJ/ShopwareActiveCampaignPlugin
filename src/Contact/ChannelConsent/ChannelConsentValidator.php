<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Contact\ChannelConsent\Validation\E164Phone;
use Mvx\ActiveCampaign\Contact\Preference\SignupConsentRecorder;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\BuildValidationEvent;
use Shopware\Core\Framework\Validation\DataBag\DataBag;
use Shopware\Core\Framework\Validation\DataValidationDefinition;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * A ticked SMS/WhatsApp checkbox at registration or checkout needs a phone number that can be
 * converted to E.164: violation MVX_AC_PHONE_INVALID at /mvxActiveCampaign/phone otherwise. The
 * number of the field wins over the billing address's number; the country is the billing
 * address's (registration: the submitted one), then the connection's default country.
 */
final readonly class ChannelConsentValidator implements EventSubscriberInterface
{
    public function __construct(
        private RequestStack $requestStack,
        private ChannelConsentSettingsProvider $settings,
        private Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'framework.validation.customer.create' => 'onCustomer',
            'framework.validation.order.create' => 'onOrder',
        ];
    }

    public function onCustomer(BuildValidationEvent $event): void
    {
        $this->add($event, 'registration');
    }

    public function onOrder(BuildValidationEvent $event): void
    {
        $this->add($event, 'checkout');
    }

    private function add(BuildValidationEvent $event, string $point): void
    {
        $data = $event->getData();
        $field = $data->get(SignupConsentRecorder::FIELD);
        $parsed = ChannelConsentRecorder::parse($field instanceof DataBag ? $field->all() : $field);
        $context = $this->requestStack->getMainRequest()?->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_CONTEXT_OBJECT);
        if ($parsed['channels'] === [] || !$context instanceof SalesChannelContext) {
            return;
        }
        $active = $this->settings->forSalesChannel($context->getSalesChannelId(), $context->getContext());
        if ($active === null || !$active['settings']->captures($point)) {
            return;
        }
        $settings = $active['settings'];
        if (array_filter($parsed['channels'], $settings->offers(...)) === []) {
            return;
        }

        $billing = $data->get('billingAddress');
        $billing = $billing instanceof DataBag ? $billing->all() : [];
        $address = $context->getCustomer()?->getActiveBillingAddress() ?? $context->getCustomer()?->getDefaultBillingAddress();
        $fallback = \is_string($billing['phoneNumber'] ?? null) && trim($billing['phoneNumber']) !== '' ? $billing['phoneNumber'] : $address?->getPhoneNumber();
        $countryId = \is_string($billing['countryId'] ?? null) && Uuid::isValid($billing['countryId']) ? $billing['countryId'] : $address?->getCountryId();
        $country = $this->countryIso($countryId) ?? $settings->defaultPhoneCountry;

        $definition = new DataValidationDefinition('mvx_active_campaign.channel_consent');
        $definition->add('phone', new E164Phone(\is_string($fallback) ? $fallback : null, $country));
        $event->getDefinition()->addSub(SignupConsentRecorder::FIELD, $definition);
    }

    private function countryIso(?string $countryId): ?string
    {
        if ($countryId === null || !Uuid::isValid($countryId)) {
            return null;
        }
        $iso = $this->connection->fetchOne('SELECT `iso` FROM `country` WHERE `id` = ?', [Uuid::fromHexToBytes($countryId)]);

        return \is_string($iso) && $iso !== '' ? $iso : null;
    }
}
