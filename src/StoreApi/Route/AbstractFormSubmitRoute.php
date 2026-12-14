<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Submit of a native ActiveCampaign form element (headless and storefront). Decorate it to change
 * the behaviour.
 */
abstract class AbstractFormSubmitRoute
{
    abstract public function getDecorated(): AbstractFormSubmitRoute;

    abstract public function submit(string $slotId, RequestDataBag $data, SalesChannelContext $context, Request $request): FormSubmitResponse;
}
