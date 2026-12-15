<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * SMS and WhatsApp consents of the logged-in customer (headless account page).
 */
abstract class AbstractChannelConsentRoute
{
    abstract public function getDecorated(): AbstractChannelConsentRoute;

    abstract public function load(SalesChannelContext $context): ChannelConsentResponse;

    abstract public function update(RequestDataBag $data, SalesChannelContext $context, Request $request): ChannelConsentResponse;
}
