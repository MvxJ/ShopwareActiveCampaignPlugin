<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Cookie;

use Mvx\ActiveCampaign\Form\Embed\EmbedCookie;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingCookie;
use Shopware\Core\Content\Cookie\Event\CookieGroupCollectEvent;
use Shopware\Core\Content\Cookie\Struct\CookieEntry;
use Shopware\Core\Content\Cookie\Struct\CookieEntryCollection;
use Shopware\Core\Content\Cookie\Struct\CookieGroup;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Cookie group "ActiveCampaign" (tracking and embedded forms) for Shopware 6.7.3 and later (CookieGroupCollectEvent). Registered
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
        $context = $event->getSalesChannelContext();
        $entries = [];
        if ($this->availability->tracking($context)) {
            $entries[] = self::entry(TrackingCookie::NAME, TrackingCookie::SNIPPET_COOKIE_NAME, TrackingCookie::VALUE, TrackingCookie::EXPIRATION_DAYS);
        }
        if ($this->availability->forms($context)) {
            $entries[] = self::entry(EmbedCookie::NAME, EmbedCookie::SNIPPET_NAME, EmbedCookie::VALUE, EmbedCookie::EXPIRATION_DAYS);
        }
        if ($entries === []) {
            return;
        }

        $group = new CookieGroup(TrackingCookie::SNIPPET_GROUP_NAME);
        $group->description = TrackingCookie::SNIPPET_GROUP_DESCRIPTION;
        $group->setEntries(new CookieEntryCollection($entries));

        $event->cookieGroupCollection->add($group);
    }

    private static function entry(string $cookie, string $snippet, string $value, int $days): CookieEntry
    {
        $entry = new CookieEntry($cookie);
        $entry->name = $snippet;
        $entry->value = $value;
        $entry->expiration = $days;

        return $entry;
    }
}
