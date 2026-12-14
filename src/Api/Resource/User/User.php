<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\User;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

final readonly class User
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public int $id,
        public string $username,
        public string $email,
        public ?string $firstName,
        public ?string $lastName,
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
            $json->string('username'),
            $json->string('email'),
            $json->nullableString('firstName'),
            $json->nullableString('lastName'),
            $data,
        );
    }
}
