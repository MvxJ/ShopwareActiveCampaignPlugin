<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\StoreApiResponse;

/**
 * {status: pending_confirmation|active|confirmed|cancelled|list, message?, alert?, alerts?}
 *
 * @extends StoreApiResponse<ArrayStruct<array<string, mixed>>>
 */
final class ProductAlertResponse extends StoreApiResponse
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private readonly array $data,
    ) {
        parent::__construct(new ArrayStruct($data, 'mvx_active_campaign_product_alert'));
    }

    public function getStatus(): string
    {
        return \is_string($this->data['status'] ?? null) ? $this->data['status'] : '';
    }

    public function getMessage(): string
    {
        return \is_string($this->data['message'] ?? null) ? $this->data['message'] : '';
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }
}
