<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Ecom;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

final readonly class EcomOrder
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public int $id,
        public string $externalId,
        public int $connectionId,
        public ?int $customerId,
        public string $email,
        public int $totalPrice,
        public string $currency,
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
            $json->string('externalid', $json->string('externalcheckoutid')),
            $json->int('connectionid'),
            $json->nullableInt('customerid'),
            $json->string('email'),
            $json->nullableInt('totalPrice') ?? 0,
            $json->string('currency'),
            $data,
        );
    }
}
