<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Config;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BusinessEvent::class)]
#[CoversClass(ConnectionEntity::class)]
final class BusinessEventTest extends TestCase
{
    public function testCatalog(): void
    {
        $values = array_map(static fn (BusinessEvent $event): string => $event->value, BusinessEvent::cases());

        static::assertSame([
            'customer_registered', 'customer_group_decided',
            'newsletter_registered', 'newsletter_confirmed', 'newsletter_unsubscribed',
            'order_placed', 'order_state_changed', 'order_payment_state_changed', 'order_delivery_state_changed',
            'product_viewed', 'category_viewed', 'search', 'added_to_cart', 'wishlist_added', 'review_submitted',
            'checkout_started', 'customer_logged_in',
        ], $values);
        foreach (BusinessEvent::cases() as $event) {
            static::assertMatchesRegularExpression('/^[a-z]+(_[a-z]+)*$/', $event->value);
            static::assertLessThanOrEqual(32, \strlen($event->value), 'ActiveCampaign event names have at most 32 characters');
            $behavioural = $event->group() === BusinessEvent::GROUP_TRACKING;
            if (!$behavioural) {
                static::assertSame($event->group(), explode('_', $event->value)[0]);
            }
            static::assertSame(!$behavioural, $event->isEnabledByDefault(), 'behavioural events are opt-in');
            static::assertSame($behavioural, $event->requiresTrackingConsent());
            static::assertSame($behavioural || $event === BusinessEvent::OrderPlaced, $event->isTracked());
        }
    }

    public function testConnectionTogglesFallBackToTheDefault(): void
    {
        $connection = new ConnectionEntity();
        static::assertTrue($connection->isEventToggled(BusinessEvent::OrderPlaced));

        $connection->assign(['eventToggles' => ['order_placed' => false, 'newsletter_confirmed' => true, 'order_state_changed' => 'no']]);
        static::assertFalse($connection->isEventToggled(BusinessEvent::OrderPlaced));
        static::assertTrue($connection->isEventToggled(BusinessEvent::NewsletterConfirmed));
        static::assertTrue($connection->isEventToggled(BusinessEvent::OrderStateChanged), 'invalid value: default');
        static::assertTrue($connection->isEventToggled(BusinessEvent::CustomerRegistered), 'missing: default');
    }
}
