<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Cookie;

use Mvx\ActiveCampaign\Tracking\Consent\TrackingCookie;
use Shopware\Core\Content\Cookie\Event\CookieGroupCollectEvent;
use Shopware\Core\Content\Cookie\Struct\CookieEntry;
use Shopware\Core\Content\Cookie\Struct\CookieEntryCollection;
use Shopware\Core\Content\Cookie\Struct\CookieGroup;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Cookie group "ActiveCampaign" for Shopware 6.7.3 and later (CookieGroupCollectEvent). Registered
 * instead of TrackingCookieProvider when the event exists (services.php), so the group is listed once.
 */
final readonly class TrackingCookieListener implements EventSubscriberInterface
{
    public function __construct(
        private TrackingCookieAvailability $availability,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [CookieGroupCollectEvent::class => 'collect'];
    }

    public function collect(CookieGroupCollectEvent $event): void
    {
        if (!$this->availability->isOffered($event->getSalesChannelContext())) {
            return;
        }

        $entry = new CookieEntry(TrackingCookie::NAME);
        $entry->name = TrackingCookie::SNIPPET_COOKIE_NAME;
        $entry->value = TrackingCookie::VALUE;
        $entry->expiration = TrackingCookie::EXPIRATION_DAYS;

        $group = new CookieGroup(TrackingCookie::SNIPPET_GROUP_NAME);
        $group->description = TrackingCookie::SNIPPET_GROUP_DESCRIPTION;
        $group->setEntries(new CookieEntryCollection([$entry]));

        $event->cookieGroupCollection->add($group);
    }
}
