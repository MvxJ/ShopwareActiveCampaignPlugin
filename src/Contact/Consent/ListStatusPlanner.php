<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Consent;

use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Contact\Preference\ListPreferenceStatus;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Mvx\ActiveCampaign\Mapping\MailingList\ListAudience;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingRule;

/**
 * List statuses of a contact from its consent, the list mappings of the connection and the list
 * preferences of the address:
 *
 *  - registered customers are matched against customer and newsletter mappings, newsletter
 *    recipients against newsletter mappings only; guests get no list (their consent is the
 *    newsletter recipient's, which is synced as its own record);
 *  - a list needs newsletter consent unless a matching customer mapping explicitly allows it
 *    without (requiresConsent = false): such lists are always active;
 *  - consent lists: granted = active, withdrawn = unsubscribed, no consent = not sent;
 *  - the default list of the connection is used when no newsletter mapping matches;
 *  - remote opt-out guard: a list without consent requirement that the contact unsubscribed from in
 *    ActiveCampaign ($blockedLists, see RemoteOptOutGuard) is not sent until consent is granted
 *    again (no silent re-subscribe);
 *  - list preferences (customer-manageable lists only): "unsubscribed" always wins; "subscribed"
 *    is active on a list without consent requirement or with granted consent, unsubscribed on
 *    withdrawn consent and not sent while consent is missing (waiting for the confirmation). A
 *    list without preference follows the rules above.
 */
final readonly class ListStatusPlanner
{
    public function __construct(
        private ListMappingResolver $resolver,
    ) {
    }

    /**
     * @param array<array-key, true>                 $blockedLists list ids the contact opted out of in ActiveCampaign
     * @param array<array-key, ListPreferenceStatus> $preferences  list preferences of the address, keyed by list id
     *
     * @return array<array-key, ListStatus> keyed by ActiveCampaign list id, sorted by id
     */
    public function plan(ContactRecord $record, string $connectionId, array $blockedLists = [], array $preferences = []): array
    {
        if ($record->guest) {
            return [];
        }

        $consent = NewsletterConsent::fromStatus($record->newsletterStatus);
        $statuses = [];
        foreach ($this->candidates($connectionId, $record->salesChannelId, $record->languageId, $record->customerGroupId, $record->isCustomer()) as $listId => $candidate) {
            $preference = $candidate->manageable ? ($preferences[(string) $listId] ?? null) : null;
            $status = $preference === null
                ? self::defaultStatus($candidate, $consent, isset($blockedLists[(string) $listId]))
                : self::preferredStatus($candidate, $consent, $preference);
            if ($status !== null) {
                $statuses[(string) $listId] = $status;
            }
        }
        ksort($statuses, \SORT_STRING);

        return $statuses;
    }

    /**
     * Lists a contact of this channel, language and group may belong on, keyed by list id.
     *
     * @return array<array-key, ListCandidate>
     */
    public function candidates(string $connectionId, string $salesChannelId, ?string $languageId, ?string $customerGroupId, bool $customer): array
    {
        $candidates = [];
        if ($customer) {
            foreach ($this->resolver->rulesFor($connectionId, ListAudience::Customer, $salesChannelId, $languageId, $customerGroupId) as $rule) {
                $candidate = self::candidate($candidates, $rule);
                $candidate->consent = $candidate->consent || $rule->requiresConsent;
                $candidate->free = $candidate->free || !$rule->requiresConsent;
            }
        }

        $newsletterRules = $this->resolver->rulesFor($connectionId, ListAudience::Newsletter, $salesChannelId, $languageId, $customerGroupId);
        foreach ($newsletterRules as $rule) {
            self::candidate($candidates, $rule)->consent = true;
        }
        $default = $this->resolver->defaultListId($connectionId);
        if ($newsletterRules === [] && $default !== null) {
            $candidates[$default] ??= new ListCandidate($default);
            $candidates[$default]->consent = true;
        }

        return $candidates;
    }

    /**
     * @param array<array-key, ListCandidate> $candidates
     */
    private static function candidate(array &$candidates, ListMappingRule $rule): ListCandidate
    {
        $candidate = $candidates[$rule->listId] ??= new ListCandidate($rule->listId);
        $candidate->rules[] = $rule;
        $candidate->manageable = $candidate->manageable || $rule->customerManageable;

        return $candidate;
    }

    private static function defaultStatus(ListCandidate $candidate, NewsletterConsent $consent, bool $blocked): ?ListStatus
    {
        return match (true) {
            $candidate->free && !$blocked => ListStatus::Active,
            $candidate->consent && $consent === NewsletterConsent::Granted => ListStatus::Active,
            $candidate->consent && $consent === NewsletterConsent::Withdrawn => ListStatus::Unsubscribed,
            default => null,
        };
    }

    private static function preferredStatus(ListCandidate $candidate, NewsletterConsent $consent, ListPreferenceStatus $preference): ?ListStatus
    {
        return match (true) {
            $preference === ListPreferenceStatus::Unsubscribed => ListStatus::Unsubscribed,
            !$candidate->needsConsent(), $consent === NewsletterConsent::Granted => ListStatus::Active,
            $consent === NewsletterConsent::Withdrawn => ListStatus::Unsubscribed,
            default => null,
        };
    }
}
