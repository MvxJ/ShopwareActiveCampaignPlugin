<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\Tracking;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventPublisher;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Checkout\Cart\Event\AfterLineItemAddedEvent;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Customer\Event\CustomerLoginEvent;
use Shopware\Core\Checkout\Customer\Event\WishlistProductAddedEvent;
use Shopware\Core\Content\Product\SalesChannel\Review\Event\ReviewFormEvent;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Behavioural events that the server sees directly (resistant to ad blockers): add to cart,
 * wishlist, review, checkout started and login. Thin: only the customer and ids are mapped; the
 * gate checks the event switch and the visitor's consent, the tracking reaction does the rest.
 * Anonymous visitors (no customer in the context) are never tracked.
 */
final readonly class StorefrontTrackingSubscriber implements EventSubscriberInterface
{
    private const MAX_CART_ITEMS = 5;
    private const CHECKOUT_SESSION_KEY = 'mvx_active_campaign_checkout_started';

    public function __construct(
        private BusinessEventPublisher $publisher,
        private RequestStack $requestStack,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            AfterLineItemAddedEvent::class => 'onLineItemAdded',
            WishlistProductAddedEvent::class => 'onWishlistAdded',
            ReviewFormEvent::class => 'onReview',
            CheckoutConfirmPageLoadedEvent::class => 'onCheckoutConfirm',
            CustomerLoginEvent::class => 'onLogin',
        ];
    }

    public function onLineItemAdded(AfterLineItemAddedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $products = array_filter($event->getLineItems(), static fn (LineItem $item): bool => $item->getType() === LineItem::PRODUCT_LINE_ITEM_TYPE && $item->getReferencedId() !== null);
        foreach (\array_slice(array_values($products), 0, self::MAX_CART_ITEMS) as $item) {
            $number = $item->getPayloadValue('productNumber');
            $this->publish(BusinessEvent::AddedToCart, $context, [
                'productId' => $item->getReferencedId(),
                'productNumber' => \is_string($number) ? $number : null,
                'label' => $item->getLabel(),
                'quantity' => $item->getQuantity(),
            ]);
        }
    }

    public function onWishlistAdded(WishlistProductAddedEvent $event): void
    {
        $this->publish(BusinessEvent::WishlistAdded, $event->getSalesChannelContext(), ['productId' => $event->getProductId()]);
    }

    public function onReview(ReviewFormEvent $event): void
    {
        $this->publisher->publish(
            BusinessEvent::ReviewSubmitted,
            $event->getSalesChannelId(),
            SyncEntity::Customer,
            $event->getCustomerId(),
            ['productId' => $event->getProductId()],
            $event->getContext(),
        );
    }

    /**
     * Once per cart and session: reloading the confirm page is not a new checkout.
     */
    public function onCheckoutConfirm(CheckoutConfirmPageLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $request = $this->requestStack->getMainRequest();
        if ($context->getCustomer() === null || $request === null || !$request->hasSession()) {
            return;
        }

        $session = $request->getSession();
        $token = $context->getToken();
        if ($session->get(self::CHECKOUT_SESSION_KEY) === $token) {
            return;
        }
        $session->set(self::CHECKOUT_SESSION_KEY, $token);

        $this->publish(BusinessEvent::CheckoutStarted, $context, [
            'amountTotal' => number_format($event->getPage()->getCart()->getPrice()->getTotalPrice(), 2, '.', ''),
            'currency' => $context->getCurrency()->getIsoCode(),
        ]);
    }

    public function onLogin(CustomerLoginEvent $event): void
    {
        $this->publisher->publish(
            BusinessEvent::CustomerLoggedIn,
            $event->getSalesChannelId(),
            SyncEntity::Customer,
            $event->getCustomerId(),
            [],
            $event->getContext(),
        );
    }

    /**
     * @param array<string, scalar|null> $data
     */
    private function publish(BusinessEvent $event, SalesChannelContext $context, array $data): void
    {
        $customer = $context->getCustomer();
        if ($customer === null) {
            return;
        }

        $this->publisher->publish($event, $context->getSalesChannelId(), SyncEntity::Customer, $customer->getId(), $data, $context->getContext());
    }
}
