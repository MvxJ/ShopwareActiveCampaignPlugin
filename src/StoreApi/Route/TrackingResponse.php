<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\StoreApiResponse;

/**
 * Answer of the tracking routes ({tracked} or {siteTracking, trackingAccountId, email}); never cached.
 *
 * @extends StoreApiResponse<ArrayStruct<array<string, mixed>>>
 */
final class TrackingResponse extends StoreApiResponse
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        parent::__construct(new ArrayStruct($data, 'mvx_active_campaign_tracking'));
        $this->setPrivate();
        $this->headers->addCacheControlDirective('no-store');
    }
}
