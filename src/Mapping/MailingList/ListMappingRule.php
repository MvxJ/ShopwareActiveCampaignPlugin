<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\MailingList;

/**
 * Active list mapping row. A null condition matches every value. Ids are hex.
 */
final readonly class ListMappingRule
{
    /**
     * @param array<string, array{label?: string, description?: string}> $labels keyed by language id (hex)
     */
    public function __construct(
        public string $listId,
        public ListAudience $audience = ListAudience::Any,
        public ?string $salesChannelId = null,
        public ?string $languageId = null,
        public ?string $customerGroupId = null,
        public bool $requiresConsent = true,
        public bool $customerManageable = false,
        public bool $offerAtSignup = false,
        public int $position = 0,
        public ?string $listName = null,
        public array $labels = [],
    ) {
    }

    public function matches(ListAudience $audience, string $salesChannelId, ?string $languageId, ?string $customerGroupId): bool
    {
        return $this->audience->matches($audience)
            && self::conditionMatches($this->salesChannelId, $salesChannelId)
            && self::conditionMatches($this->languageId, $languageId)
            && self::conditionMatches($this->customerGroupId, $customerGroupId);
    }

    private static function conditionMatches(?string $condition, ?string $value): bool
    {
        return $condition === null || $condition === $value;
    }
}
