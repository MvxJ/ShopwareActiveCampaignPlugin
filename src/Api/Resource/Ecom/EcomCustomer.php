<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Ecom;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

final readonly class EcomCustomer
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public int $id,
        public int $connectionId,
        public string $externalId,
        public string $email,
        public bool $acceptsMarketing,
        public array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $json = new JsonObject($data);

        return new self(
            $json->int('id'),
            $json->int('connectionid'),
            $json->string('externalid'),
            $json->string('email'),
            $json->bool('acceptsMarketing'),
            $data,
        );
    }
}
