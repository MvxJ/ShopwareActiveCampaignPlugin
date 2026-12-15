<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

use Mvx\ActiveCampaign\Contact\Consent\ListCandidate;
use Mvx\ActiveCampaign\Contact\Consent\ListStatusPlanner;
use Shopware\Core\Defaults;

/**
 * Customer-manageable lists of a contact (the candidates of ListStatusPlanner with a manageable
 * mapping), deduplicated by list id and sorted by position and label. Label fallback: display
 * language, system default language, list name, list id. No ActiveCampaign call.
 */
final readonly class ManageableListProvider
{
    public function __construct(
        private ListStatusPlanner $planner,
    ) {
    }

    /**
     * @param string|null $languageId        language the mappings are matched against (the contact's)
     * @param string      $displayLanguageId language of the labels
     *
     * @return array<array-key, ManageableList> keyed by list id
     */
    public function lists(
        string $connectionId,
        string $salesChannelId,
        ?string $languageId,
        ?string $customerGroupId,
        bool $customer,
        string $displayLanguageId,
    ): array {
        $lists = [];
        foreach ($this->planner->candidates($connectionId, $salesChannelId, $languageId, $customerGroupId, $customer) as $listId => $candidate) {
            if ($candidate->manageable) {
                $lists[(string) $listId] = self::list((string) $listId, $candidate, strtolower($displayLanguageId));
            }
        }
        uasort($lists, static fn (ManageableList $a, ManageableList $b): int => [$a->position, $a->label, $a->listId] <=> [$b->position, $b->label, $b->listId]);

        return $lists;
    }

    private static function list(string $listId, ListCandidate $candidate, string $displayLanguageId): ManageableList
    {
        $display = [];
        $fallback = [];
        $name = null;
        $position = null;
        $offer = false;
        foreach ($candidate->rules as $rule) {
            if (!$rule->customerManageable) {
                continue;
            }
            $display += $rule->labels[$displayLanguageId] ?? [];
            $fallback += $rule->labels[Defaults::LANGUAGE_SYSTEM] ?? [];
            $name ??= $rule->listName;
            $position = $position === null ? $rule->position : min($position, $rule->position);
            $offer = $offer || $rule->offerAtSignup;
        }

        $texts = $display + $fallback;

        return new ManageableList($listId, $texts['label'] ?? $name ?? '#' . $listId, $texts['description'] ?? null, $offer, $position ?? 0, $candidate->needsConsent());
    }
}
