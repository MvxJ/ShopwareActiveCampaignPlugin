<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Tracking;

use Mvx\ActiveCampaign\Storefront\Tracking\BeaconThrottle;
use Mvx\ActiveCampaign\Tracking\Consent\CookieTrackingConsent;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingCookie;
use Mvx\ActiveCampaign\Tracking\Event\CustomEventName;
use Mvx\ActiveCampaign\Tracking\Event\EventDataBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[CoversClass(CookieTrackingConsent::class)]
#[CoversClass(BeaconThrottle::class)]
#[CoversClass(CustomEventName::class)]
final class TrackingConsentTest extends TestCase
{
    public function testConsentNeedsTheCookieOfTheMainRequest(): void
    {
        $stack = new RequestStack();
        $consent = new CookieTrackingConsent($stack);
        static::assertFalse($consent->isGranted(), 'no request (CLI, queue)');

        $stack->push(new Request());
        static::assertFalse($consent->isGranted(), 'no cookie');
        $stack->pop();

        $stack->push(new Request([], [], [], [TrackingCookie::NAME => '0']));
        static::assertFalse($consent->isGranted(), 'other value');
        $stack->pop();

        $stack->push(new Request([], [], [], [TrackingCookie::NAME => '1']));
        static::assertTrue($consent->isGranted());
        $stack->pop();

        $storeApi = new Request([], [], [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['store-api']], [TrackingCookie::NAME => '1']);
        $stack->push($storeApi);
        static::assertFalse($consent->isGranted(), 'Store API requests have no cookie consent');
    }

    public function testThrottleLimitsRepeatsAndRate(): void
    {
        $session = new Session(new MockArraySessionStorage());
        static::assertTrue(BeaconThrottle::allow($session, 'product:a', 1000));
        static::assertFalse(BeaconThrottle::allow($session, 'product:a', 1100), 'same page within 10 minutes');
        static::assertTrue(BeaconThrottle::allow($session, 'product:a', 1000 + BeaconThrottle::REPEAT_SECONDS + 1));

        for ($i = 0; $i < BeaconThrottle::MAX_PER_MINUTE; ++$i) {
            BeaconThrottle::allow($session, 'p' . $i, 5000);
        }
        static::assertFalse(BeaconThrottle::allow($session, 'another', 5010), 'at most 30 per minute');
        static::assertTrue(BeaconThrottle::allow($session, 'another', 5061));
    }

    public function testCustomEventNames(): void
    {
        static::assertSame('newsletter_popup', CustomEventName::normalize(' Newsletter_Popup '));
        static::assertNull(CustomEventName::normalize('with space'));
        static::assertNull(CustomEventName::normalize(str_repeat('a', 33)));
        static::assertNull(CustomEventName::normalize('order_placed'), 'catalog names are reserved');
    }

    public function testEventDataIsTrimmedAndCut(): void
    {
        static::assertNull(EventDataBuilder::truncate("  \n "));
        static::assertSame('a b', EventDataBuilder::truncate(" a \n b "));
        static::assertSame(255, mb_strlen((string) EventDataBuilder::truncate(str_repeat('ä', 300))));
    }
}
