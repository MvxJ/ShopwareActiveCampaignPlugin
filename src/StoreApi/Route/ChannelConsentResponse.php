<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\StoreApiResponse;

/**
 * SMS/WhatsApp consents of the customer. Never cached.
 *
 * @extends StoreApiResponse<ArrayStruct<array{available: bool, phone: ?string, channels: list<array{channel: string, label: string, status: string, phone: ?string, grantedAt: ?string, withdrawnAt: ?string}>}>>
 */
final class ChannelConsentResponse extends StoreApiResponse
{
    /**
     * @param array{available: bool, phone: ?string, channels: list<array{channel: string, label: string, status: string, phone: ?string, grantedAt: ?string, withdrawnAt: ?string}>} $consents
     */
    public function __construct(
        private readonly array $consents,
    ) {
        parent::__construct(new ArrayStruct($consents, 'mvx_active_campaign_channel_consents'));
        $this->setPrivate();
        $this->headers->addCacheControlDirective('no-store');
    }

    /**
     * @return array{available: bool, phone: ?string, channels: list<array{channel: string, label: string, status: string, phone: ?string, grantedAt: ?string, withdrawnAt: ?string}>}
     */
    public function getConsents(): array
    {
        return $this->consents;
    }
}
