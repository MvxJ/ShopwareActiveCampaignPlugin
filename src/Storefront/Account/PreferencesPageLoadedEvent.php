<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Account;

use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\PageLoadedEvent;
use Symfony\Component\HttpFoundation\Request;

final class PreferencesPageLoadedEvent extends PageLoadedEvent
{
    public function __construct(
        protected PreferencesPage $page,
        SalesChannelContext $salesChannelContext,
        Request $request,
    ) {
        parent::__construct($salesChannelContext, $request);
    }

    public function getPage(): PreferencesPage
    {
        return $this->page;
    }
}
