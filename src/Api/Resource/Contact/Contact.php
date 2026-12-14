<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Contact;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

final readonly class Contact
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public int $id,
        public string $email,
        public ?string $firstName,
        public ?string $lastName,
        public ?string $phone,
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
            $json->string('email'),
            $json->nullableString('firstName'),
            $json->nullableString('lastName'),
            $json->nullableString('phone'),
            $data,
        );
    }
}
