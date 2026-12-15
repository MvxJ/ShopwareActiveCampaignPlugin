<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Product alerts (back in stock, price drop) for headless and storefront: subscribe, confirm the
 * double opt-in, list and cancel the customer's alerts (a guest cancels with the signed link).
 * Decorate it to change the behaviour.
 */
abstract class AbstractProductAlertRoute
{
    abstract public function getDecorated(): AbstractProductAlertRoute;

    abstract public function subscribe(RequestDataBag $data, SalesChannelContext $context, Request $request): ProductAlertResponse;

    abstract public function confirm(RequestDataBag $data, SalesChannelContext $context): ProductAlertResponse;

    abstract public function list(SalesChannelContext $context): ProductAlertResponse;

    abstract public function cancel(string $id, RequestDataBag $data, SalesChannelContext $context): ProductAlertResponse;
}
