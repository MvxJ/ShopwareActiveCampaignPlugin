<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Double opt-in confirmation of a form submission (headless and storefront).
 */
abstract class AbstractFormConfirmRoute
{
    abstract public function getDecorated(): AbstractFormConfirmRoute;

    abstract public function confirm(RequestDataBag $data, SalesChannelContext $context): FormSubmitResponse;
}
