<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Request;

use Mvx\ActiveCampaign\Api\Resource\BulkImport\BulkContact;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Contact\Consent\NewsletterConsent;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;

/**
 * What a contact payload asks ActiveCampaign for: the contact data, the list statuses, the consent
 * the optional note with the link to the customer in the administration and the tags.
 */
final readonly class ContactRequest
{
    /**
     * @param array<array-key, ListStatus> $lists keyed by list id
     */
    public function __construct(
        public ContactPayload $contact,
        public array $lists,
        public NewsletterConsent $consent,
        public ?string $noteUrl,
        public TagPlan $tags = new TagPlan(),
    ) {
    }

    public function toBulkContact(): BulkContact
    {
        $subscribe = [];
        $unsubscribe = [];
        foreach ($this->lists as $listId => $status) {
            if ($status === ListStatus::Active) {
                $subscribe[] = (int) $listId;
            } else {
                $unsubscribe[] = (int) $listId;
            }
        }

        return new BulkContact(
            $this->contact->email,
            $this->contact->firstName,
            $this->contact->lastName,
            $this->contact->phone,
            $this->contact->fieldValues,
            $this->tags->add,
            $subscribe,
            $unsubscribe,
        );
    }
}
