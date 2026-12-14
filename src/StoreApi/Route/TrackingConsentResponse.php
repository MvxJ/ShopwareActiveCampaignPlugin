<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\StoreApiResponse;

/**
 * Stored tracking consent of the context token and the offered cookie entries.
 *
 * @extends StoreApiResponse<ArrayStruct<array{granted: bool, offered: bool, cookies: list<array{name: string, value: string, expirationDays: int}>}>>
 */
final class TrackingConsentResponse extends StoreApiResponse
{
    /**
     * @param list<array{name: string, value: string, expirationDays: int}> $cookies
     */
    public function __construct(bool $granted, bool $offered, array $cookies)
    {
        parent::__construct(new ArrayStruct(['granted' => $granted, 'offered' => $offered, 'cookies' => $cookies], 'mvx_active_campaign_tracking_consent'));
    }
}
