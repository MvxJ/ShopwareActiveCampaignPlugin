<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerRegisterEvent;
use Shopware\Core\Checkout\Customer\Event\GuestCustomerRegisterEvent;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Consent checkbox with list choice at registration and checkout: reads the optional body field
 * `mvxActiveCampaign: {consent: bool, lists: [list id]}` of the main request (storefront form or
 * Store API JSON of /account/register and /checkout/order) and stores "subscribed" for the chosen
 * offered lists, then asks for newsletter consent (double opt-in per the shop's newsletter
 * settings). Unticked lists are not stored.
 *
 * The field is read from the main request, so a project that decorates the core routes and builds
 * its own request must pass it on.
 */
final readonly class SignupConsentRecorder implements EventSubscriberInterface
{
    public const FIELD = 'mvxActiveCampaign';
    private const HANDLED = '_mvx_active_campaign_signup_handled';

    public function __construct(
        private RequestStack $requestStack,
        private ContactRecordLoader $records,
        private PreferenceUpdater $updater,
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
        $this->record($event->getCustomer()->getId(), $event->getSalesChannelContext(), PreferenceSource::Registration);
    }

    public function onOrder(CheckoutOrderPlacedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $customerId = $context->getCustomer()?->getId() ?? $event->getOrder()->getOrderCustomer()?->getCustomerId();
        if ($customerId !== null) {
            $this->record($customerId, $context, PreferenceSource::Checkout);
        }
    }

    /**
     * @return array{consent: bool, lists: list<string>}|null
     */
    public static function parse(mixed $field): ?array
    {
        if (!\is_array($field)) {
            return null;
        }
        $lists = [];
        foreach (\is_array($field['lists'] ?? null) ? $field['lists'] : [] as $listId) {
            if ((\is_string($listId) || \is_int($listId)) && preg_match('/^[0-9A-Za-z_-]{1,64}$/', (string) $listId) === 1) {
                $lists[] = (string) $listId;
            }
        }

        return ['consent' => filter_var($field['consent'] ?? false, \FILTER_VALIDATE_BOOL), 'lists' => array_values(array_unique($lists))];
    }

    private function record(string $customerId, SalesChannelContext $context, PreferenceSource $source): void
    {
        $request = $this->requestStack->getMainRequest();
        $field = $request === null ? null : self::parse($request->request->all()[self::FIELD] ?? null);
        if ($request === null || $field === null || !$field['consent'] || $request->attributes->getBoolean(self::HANDLED)) {
            return;
        }
        $record = $this->records->load(SyncEntity::Customer, [$customerId])[$customerId] ?? null;
        if ($record === null || $record->email === '') {
            return;
        }
        $request->attributes->set(self::HANDLED, true);
        $this->updater->signup($context, $record, $field['lists'], $source, self::ip($request));
    }

    private static function ip(Request $request): ?string
    {
        return $request->getClientIp();
    }
}
