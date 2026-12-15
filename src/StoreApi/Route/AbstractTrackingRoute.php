<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Event tracking and site tracking identity for headless frontends (the storefront uses the beacon).
 */
abstract class AbstractTrackingRoute
{
    abstract public function getDecorated(): AbstractTrackingRoute;

    abstract public function event(RequestDataBag $data, SalesChannelContext $context): TrackingResponse;

    abstract public function identity(SalesChannelContext $context): TrackingResponse;
}
