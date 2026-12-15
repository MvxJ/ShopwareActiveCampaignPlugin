<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Mvx\ActiveCampaign\Contact\Phone\PhoneNormalizer;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceSource;
use Mvx\ActiveCampaign\Contact\Preference\SignupConsentRecorder;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerRegisterEvent;
use Shopware\Core\Checkout\Customer\Event\GuestCustomerRegisterEvent;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * SMS/WhatsApp checkboxes at registration and checkout, separate from the e-mail consent: reads
 * `mvxActiveCampaign: {channels: {sms: bool, whatsapp: bool}, phone: string}` of the main request
 * (storefront form or Store API JSON of /account/register and /checkout/order) and grants the
 * ticked channels the connection offers at that point. The phone falls back to the billing
 * address's number; ChannelConsentValidator rejects a missing or unusable number before.
 */
final readonly class ChannelConsentRecorder implements EventSubscriberInterface
{
    private const HANDLED = '_mvx_active_campaign_channel_consent_handled';

    public function __construct(
        private RequestStack $requestStack,
        private ContactRecordLoader $records,
        private ChannelConsentSettingsProvider $settings,
        private ChannelConsentUpdater $updater,
        private ChannelConsentTexts $texts,
        private PhoneNormalizer $normalizer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CustomerRegisterEvent::class => 'onRegister',
            GuestCustomerRegisterEvent::class => 'onRegister',
            CheckoutOrderPlacedEvent::class => 'onOrder',
        ];
    }

    public function onRegister(CustomerRegisterEvent $event): void
    {
        $this->record($event->getCustomer()->getId(), $event->getSalesChannelContext(), 'registration', PreferenceSource::Registration);
    }

    public function onOrder(CheckoutOrderPlacedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $customerId = $context->getCustomer()?->getId() ?? $event->getOrder()->getOrderCustomer()?->getCustomerId();
        if ($customerId !== null) {
            $this->record($customerId, $context, 'checkout', PreferenceSource::Checkout);
        }
    }

    /**
     * @return array{channels: list<ConsentChannel>, phone: ?string}
     */
    public static function parse(mixed $field): array
    {
        $channels = [];
        $phone = null;
        if (\is_array($field)) {
            foreach (\is_array($field['channels'] ?? null) ? $field['channels'] : [] as $key => $value) {
                $channel = ConsentChannel::tryFrom((string) $key);
                if ($channel !== null && filter_var($value, \FILTER_VALIDATE_BOOL)) {
                    $channels[$channel->value] = $channel;
                }
            }
            $phone = \is_string($field['phone'] ?? null) && trim($field['phone']) !== '' ? mb_substr(trim($field['phone']), 0, 64) : null;
        }

        return ['channels' => array_values($channels), 'phone' => $phone];
    }

    private function record(string $customerId, SalesChannelContext $context, string $point, PreferenceSource $source): void
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || $request->attributes->getBoolean(self::HANDLED)) {
            return;
        }
        $body = $request->request->all();
        $field = self::parse($body[SignupConsentRecorder::FIELD] ?? null);
        $active = $field['channels'] === [] ? null : $this->settings->forSalesChannel($context->getSalesChannelId(), $context->getContext());
        if ($active === null || !$active['settings']->captures($point)) {
            return;
        }
        $settings = $active['settings'];
        $channels = array_values(array_filter($field['channels'], $settings->offers(...)));
        $record = $this->records->load(SyncEntity::Customer, [$customerId])[$customerId] ?? null;
        if ($channels === [] || $record === null || $record->email === '') {
            return;
        }
        $billingPhone = \is_array($body['billingAddress'] ?? null) && \is_string($body['billingAddress']['phoneNumber'] ?? null) ? $body['billingAddress']['phoneNumber'] : null;
        $phone = $this->normalizer->normalize($field['phone'] ?? $billingPhone ?? $record->phone, $record->countryIso ?? $settings->defaultPhoneCountry);
        if ($phone === null) {
            return;
        }
        $request->attributes->set(self::HANDLED, true);
        $texts = [];
        foreach ($channels as $channel) {
            $texts[$channel->value] = $this->texts->text($settings, $channel);
        }
        $this->updater->grant($record->salesChannelId, $record->email, $customerId, $channels, $phone, $source->value, $texts, $request->getClientIp(), $context->getContext());
    }
}
