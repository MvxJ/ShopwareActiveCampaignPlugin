<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Ecom;

final readonly class EcomCustomerPayload
{
    public function __construct(
        public int $connectionId,
        public string $externalId,
        public string $email,
        public bool $acceptsMarketing = false,
    ) {
    }

    /**
     * @return array{ecomCustomer: array<string, string|int>}
     */
    public function toArray(): array
    {
        return ['ecomCustomer' => [
            'connectionid' => (string) $this->connectionId,
            'externalid' => $this->externalId,
            'email' => $this->email,
            'acceptsMarketing' => $this->acceptsMarketing ? '1' : '0',
        ]];
    }
}
