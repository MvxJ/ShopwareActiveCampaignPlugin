<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * List preferences of the logged-in customer (headless preference center).
 */
abstract class AbstractCustomerPreferencesRoute
{
    abstract public function getDecorated(): AbstractCustomerPreferencesRoute;

    abstract public function load(SalesChannelContext $context): CustomerPreferencesResponse;

    abstract public function update(RequestDataBag $data, SalesChannelContext $context, Request $request): CustomerPreferencesResponse;
}
