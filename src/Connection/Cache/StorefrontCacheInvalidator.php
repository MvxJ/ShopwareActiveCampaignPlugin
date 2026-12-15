<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Cache;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\System\SystemConfig\Event\SystemConfigChangedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Storefront pages depend on the plugin configuration and the connections (tracking options, the
 * tracking cookie, form elements), but the HTTP cache does not know that. Every storefront page is
 * tagged with TAG (Storefront\Tracking\TrackingPageSubscriber); a change of a connection, of its
 * sales channels or of the plugin configuration invalidates the tag, so cached pages are rebuilt.
 * The tracking setup (stored with plain SQL) calls invalidate() itself.
 */
final readonly class StorefrontCacheInvalidator implements EventSubscriberInterface
{
    public const TAG = 'mvx-active-campaign-storefront';

    public function __construct(
        private CacheInvalidator $cacheInvalidator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'activecampaign_connection.written' => 'invalidate',
            'activecampaign_connection.deleted' => 'invalidate',
            'activecampaign_connection_sales_channel.written' => 'invalidate',
            'activecampaign_connection_sales_channel.deleted' => 'invalidate',
            SystemConfigChangedEvent::class => 'onConfigChanged',
        ];
    }

    public function onConfigChanged(SystemConfigChangedEvent $event): void
    {
        if (str_starts_with($event->getKey(), ConfigKey::PREFIX)) {
            $this->invalidate();
        }
    }

    public function invalidate(): void
    {
        $this->cacheInvalidator->invalidate([self::TAG]);
    }
}
