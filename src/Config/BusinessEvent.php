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

    public const GROUP_CUSTOMER = 'customer';
    public const GROUP_NEWSLETTER = 'newsletter';
    public const GROUP_ORDER = 'order';

    public function group(): string
    {
        return match ($this) {
            self::CustomerRegistered, self::CustomerGroupDecided => self::GROUP_CUSTOMER,
            self::NewsletterRegistered, self::NewsletterConfirmed, self::NewsletterUnsubscribed => self::GROUP_NEWSLETTER,
            self::OrderPlaced, self::OrderStateChanged, self::OrderPaymentStateChanged, self::OrderDeliveryStateChanged => self::GROUP_ORDER,
        };
    }

    public function isEnabledByDefault(): bool
    {
        return true;
    }

    /**
     * Behavioural (storefront tracking) events may only be sent with the visitor's tracking
     * consent. None of the current events is behavioural; event tracking adds such cases together
     * with its consent check.
     */
    public function requiresTrackingConsent(): bool
    {
        return false;
    }
}
