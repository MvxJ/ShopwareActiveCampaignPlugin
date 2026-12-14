<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Consent;

use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Mvx\ActiveCampaign\Mapping\MailingList\ListAudience;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingRule;

/**
 * List statuses of a contact from its consent and the list mappings of the connection:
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
 *    again (no silent re-subscribe).
 */
final readonly class ListStatusPlanner
{
    public function __construct(
        private ListMappingResolver $resolver,
    ) {
    }

    /**
     * @param array<string, true> $blockedLists list ids the contact opted out of in ActiveCampaign
     *
     * @return array<array-key, ListStatus> keyed by ActiveCampaign list id, sorted by id
     */
    public function plan(ContactRecord $record, string $connectionId, array $blockedLists = []): array
    {
        if ($record->guest) {
            return [];
        }

        $free = [];
        $consentLists = [];
        if ($record->isCustomer()) {
            foreach ($this->rules($record, $connectionId, ListAudience::Customer) as $rule) {
                if ($rule->requiresConsent) {
                    $consentLists[$rule->listId] = true;
                } else {
                    $free[$rule->listId] = true;
                }
            }
        }

        $newsletterLists = [];
        foreach ($this->rules($record, $connectionId, ListAudience::Newsletter) as $rule) {
            $newsletterLists[$rule->listId] = true;
        }
        $default = $this->resolver->defaultListId($connectionId);
        if ($newsletterLists === [] && $default !== null) {
            $newsletterLists[$default] = true;
        }
        $consentLists += $newsletterLists;

        $statuses = [];
        $consent = NewsletterConsent::fromStatus($record->newsletterStatus);
        if ($consent !== NewsletterConsent::None) {
            $status = $consent === NewsletterConsent::Granted ? ListStatus::Active : ListStatus::Unsubscribed;
            foreach (array_keys($consentLists) as $listId) {
                $statuses[(string) $listId] = $status;
            }
        }
        foreach (array_keys($free) as $listId) {
            if (!isset($blockedLists[(string) $listId])) {
                $statuses[(string) $listId] = ListStatus::Active;
            }
        }
        ksort($statuses, \SORT_STRING);

        return $statuses;
    }

    /**
     * @return list<ListMappingRule>
     */
    private function rules(ContactRecord $record, string $connectionId, ListAudience $audience): array
    {
        return $this->resolver->rulesFor($connectionId, $audience, $record->salesChannelId, $record->languageId, $record->customerGroupId);
    }
}
