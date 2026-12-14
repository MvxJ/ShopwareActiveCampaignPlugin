<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Ecom;

final readonly class EcomConnectionPayload
{
    public function __construct(
        public string $service,
        public string $externalId,
        public string $name,
        public string $logoUrl,
        public string $linkUrl,
    ) {
    }

    /**
     * @return array{connection: array<string, string>}
     */
    public function toArray(): array
    {
        return ['connection' => [
            'service' => $this->service,
            'externalid' => $this->externalId,
            'name' => $this->name,
            'logoUrl' => $this->logoUrl,
            'linkUrl' => $this->linkUrl,
        ]];
    }
}
