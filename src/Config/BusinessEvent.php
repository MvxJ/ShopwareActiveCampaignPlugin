<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Config;

/**
 * Business events (events in time, not record state) the plugin reacts to. Every event can be
 * switched off per connection (activecampaign_connection.event_toggles); a missing value uses
 * isEnabledByDefault(). Only events with a reaction are listed: an owner adds its case together
 * with the reaction.
 */
enum BusinessEvent: string
{
    case CustomerRegistered = 'customer_registered';
    case CustomerGroupDecided = 'customer_group_decided';
    case NewsletterRegistered = 'newsletter_registered';
    case NewsletterConfirmed = 'newsletter_confirmed';
    case NewsletterUnsubscribed = 'newsletter_unsubscribed';
    case OrderPlaced = 'order_placed';
    case OrderStateChanged = 'order_state_changed';
    case OrderPaymentStateChanged = 'order_payment_state_changed';
    case OrderDeliveryStateChanged = 'order_delivery_state_changed';
    case ProductViewed = 'product_viewed';
    case CategoryViewed = 'category_viewed';
    case Search = 'search';
    case AddedToCart = 'added_to_cart';
    case WishlistAdded = 'wishlist_added';
    case ReviewSubmitted = 'review_submitted';
    case CheckoutStarted = 'checkout_started';
    case CustomerLoggedIn = 'customer_logged_in';

    public const GROUP_CUSTOMER = 'customer';
    public const GROUP_NEWSLETTER = 'newsletter';
    public const GROUP_ORDER = 'order';
    public const GROUP_TRACKING = 'tracking';

    public function group(): string
    {
        return match ($this) {
            self::CustomerRegistered, self::CustomerGroupDecided => self::GROUP_CUSTOMER,
            self::NewsletterRegistered, self::NewsletterConfirmed, self::NewsletterUnsubscribed => self::GROUP_NEWSLETTER,
            self::OrderPlaced, self::OrderStateChanged, self::OrderPaymentStateChanged, self::OrderDeliveryStateChanged => self::GROUP_ORDER,
            self::ProductViewed, self::CategoryViewed, self::Search, self::AddedToCart, self::WishlistAdded,
            self::ReviewSubmitted, self::CheckoutStarted, self::CustomerLoggedIn => self::GROUP_TRACKING,
        };
    }

    /**
     * Behavioural events are opt-in per connection: they only feed event tracking.
     */
    public function isEnabledByDefault(): bool
    {
        return $this->group() !== self::GROUP_TRACKING;
    }

    /**
     * Behavioural (storefront tracking) events are only published with the visitor's tracking
     * consent (Tracking\Consent\TrackingConsentInterface, checked by BusinessEventGate).
     */
    public function requiresTrackingConsent(): bool
    {
        return $this->group() === self::GROUP_TRACKING;
    }

    /**
     * Events sent to ActiveCampaign event tracking (name = value). order_placed is tracked as well,
     * but it is not behavioural: it also drives the order sync, so the tracking reaction checks the
     * consent for it itself.
     */
    public function isTracked(): bool
    {
        return $this->requiresTrackingConsent() || $this === self::OrderPlaced;
    }
}
