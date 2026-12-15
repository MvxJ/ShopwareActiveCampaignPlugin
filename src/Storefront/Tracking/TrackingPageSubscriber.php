<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Tracking;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Cache\StorefrontCacheInvalidator;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Shopware\Core\Framework\Adapter\Cache\Event\AddCacheTagEvent;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Storefront\Page\GenericPageLoadedEvent;
use Shopware\Storefront\Page\Navigation\NavigationPageLoadedEvent;
use Shopware\Storefront\Page\Page;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Shopware\Storefront\Page\Search\SearchPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Options of the storefront tracking plugin as page extension "mvxActiveCampaignTracking". They hold
 * no personal data (the page may be served from the HTTP cache): the site tracking account id, the
 * module switches, the beacon URLs and the viewed product, category or search term. Every page is
 * tagged for the HTTP cache (Connection\Cache\StorefrontCacheInvalidator).
 */
final readonly class TrackingPageSubscriber implements EventSubscriberInterface
{
    public const EXTENSION = 'mvxActiveCampaignTracking';

    public function __construct(
        private ConnectionModuleGate $gate,
        private UrlGeneratorInterface $urls,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            GenericPageLoadedEvent::class => 'onPage',
            ProductPageLoadedEvent::class => 'onProductPage',
            NavigationPageLoadedEvent::class => 'onNavigationPage',
            SearchPageLoadedEvent::class => 'onSearchPage',
        ];
    }

    public function onPage(GenericPageLoadedEvent $event): void
    {
        // the page depends on the plugin configuration and the connection, also when tracking is off
        $this->dispatcher->dispatch(new AddCacheTagEvent(StorefrontCacheInvalidator::TAG));
        $context = $event->getSalesChannelContext();
        $siteConnection = $this->gate->connectionFor(Module::SiteTracking, $context->getSalesChannelId(), $context->getContext());
        $events = $this->gate->isEnabled(Module::EventTracking, $context->getSalesChannelId(), $context->getContext());
        $accountId = $siteConnection?->getSiteTrackingAccountId();
        if (!$events && $accountId === null) {
            return;
        }

        $event->getPage()->addExtension(self::EXTENSION, new ArrayStruct([
            'accountId' => $accountId,
            'site' => $accountId !== null,
            'events' => $events,
            'pageUrl' => $this->urls->generate('frontend.mvx-active-campaign.tracking.page'),
            'eventUrl' => $this->urls->generate('frontend.mvx-active-campaign.tracking.event'),
            'page' => null,
        ]));
    }

    public function onProductPage(ProductPageLoadedEvent $event): void
    {
        self::setPage($event->getPage(), ['type' => 'product', 'id' => $event->getPage()->getProduct()->getId()]);
    }

    public function onNavigationPage(NavigationPageLoadedEvent $event): void
    {
        $categoryId = $event->getPage()->getNavigationId();
        if ($categoryId !== null) {
            self::setPage($event->getPage(), ['type' => 'category', 'id' => $categoryId]);
        }
    }

    public function onSearchPage(SearchPageLoadedEvent $event): void
    {
        self::setPage($event->getPage(), ['type' => 'search', 'term' => mb_substr($event->getPage()->getSearchTerm(), 0, 255)]);
    }

    /**
     * @param array<string, string> $reference
     */
    private static function setPage(Page $page, array $reference): void
    {
        $options = $page->getExtension(self::EXTENSION);
        if ($options instanceof ArrayStruct && $options->get('events') === true) {
            $options->set('page', $reference);
        }
    }
}
