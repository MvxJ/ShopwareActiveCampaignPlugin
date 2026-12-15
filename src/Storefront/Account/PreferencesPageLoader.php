<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Account;

use Mvx\ActiveCampaign\StoreApi\Route\AbstractCustomerPreferencesRoute;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\GenericPageLoader;
use Shopware\Storefront\Page\GenericPageLoaderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Loads the preferences page through the Store API route (same data as headless shops).
 */
final readonly class PreferencesPageLoader
{
    public function __construct(
        #[Autowire(service: GenericPageLoader::class)]
        private GenericPageLoaderInterface $genericLoader,
        private AbstractCustomerPreferencesRoute $route,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    public function load(Request $request, SalesChannelContext $context): PreferencesPage
    {
        $page = PreferencesPage::createFrom($this->genericLoader->load($request, $context));
        $page->setPreferences($this->route->load($context)->getPreferences());
        $page->getMetaInformation()?->setRobots('noindex,follow');
        $this->dispatcher->dispatch(new PreferencesPageLoadedEvent($page, $context, $request));

        return $page;
    }
}
