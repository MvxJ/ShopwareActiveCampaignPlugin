<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Account;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

/**
 * GET /settings/account (Admin users only). It does not list the features of the plan.
 * Which field carries the account name is not documented (@todo sandbox).
 */
final readonly class AccountInfo
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public ?string $name,
        public ?string $accountUrl,
        public ?int $subscriberLimit,
        public ?bool $trial,
        public array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data the "account" object
     */
    public static function fromArray(array $data): self
    {
        $json = new JsonObject($data);
        $account = $json->nullableString('account');
        $url = $account !== null && str_contains($account, '.') ? $account : null;

        return new self(
            $json->nullableString('name') ?? $json->nullableString('companyName') ?? ($url === null ? $account : null),
            $url,
            $json->nullableInt('subscriber_limit'),
            $json->has('trial') ? $json->bool('trial') : null,
            $data,
        );
    }
}
