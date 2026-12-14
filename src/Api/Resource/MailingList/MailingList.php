<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\MailingList;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

final readonly class MailingList
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $stringId,
        public array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $json = new JsonObject($data);

        return new self($json->int('id'), $json->string('name'), $json->string('stringid'), $data);
    }
}
