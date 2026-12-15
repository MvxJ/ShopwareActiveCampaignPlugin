<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Consent;

use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingRule;

/**
 * A list a contact may belong on (see ListStatusPlanner::candidates()): a consent list needs
 * newsletter consent, a free list does not (a list can be both: free wins), a manageable list
 * follows the customer's list preference. $rules are the matching mappings (none for the default
 * list).
 */
final class ListCandidate
{
    /**
     * @param list<ListMappingRule> $rules
     */
    public function __construct(
        public readonly string $listId,
        public bool $consent = false,
        public bool $free = false,
        public bool $manageable = false,
        public array $rules = [],
    ) {
    }

    public function needsConsent(): bool
    {
        return $this->consent && !$this->free;
    }
}
