<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\MailingList;

/**
 * List mappings are additive: a contact goes on every list whose rule matches. When no rule
 * matches, the connection's default list is used (if any).
 */
final class ListMappingMatcher
{
    /**
     * @param list<ListMappingRule> $rules active rules of one connection
     *
     * @return list<string> ActiveCampaign list ids, without duplicates, in rule order
     */
    public function match(
        array $rules,
        ListAudience $audience,
        string $salesChannelId,
        ?string $languageId,
        ?string $customerGroupId,
        ?string $defaultListId,
    ): array {
        $listIds = [];
        foreach ($rules as $rule) {
            if ($rule->matches($audience, $salesChannelId, $languageId, $customerGroupId)) {
                $listIds[$rule->listId] = true;
            }
        }

        if ($listIds === [] && $defaultListId !== null && $defaultListId !== '') {
            return [$defaultListId];
        }

        return array_map('strval', array_keys($listIds));
    }

    /**
     * Matching rules without the default list fallback, in rule order.
     *
     * @param list<ListMappingRule> $rules
     *
     * @return list<ListMappingRule>
     */
    public function matchingRules(array $rules, ListAudience $audience, string $salesChannelId, ?string $languageId, ?string $customerGroupId): array
    {
        return array_values(array_filter(
            $rules,
            static fn (ListMappingRule $rule): bool => $rule->matches($audience, $salesChannelId, $languageId, $customerGroupId),
        ));
    }
}
