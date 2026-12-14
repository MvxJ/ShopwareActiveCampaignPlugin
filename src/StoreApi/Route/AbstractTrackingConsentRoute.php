<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Tracking consent of headless frontends (stored in the context token).
 */
abstract class AbstractTrackingConsentRoute
{
    abstract public function getDecorated(): AbstractTrackingConsentRoute;

    abstract public function load(SalesChannelContext $context): TrackingConsentResponse;

    abstract public function save(RequestDataBag $data, SalesChannelContext $context): TrackingConsentResponse;
}
