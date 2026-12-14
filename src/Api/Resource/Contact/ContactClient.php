<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Contact;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

/**
 * Contacts, list subscriptions and tags of contacts.
 */
final readonly class ContactClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    /**
     * Creates the contact or updates the one with the same e-mail address (POST /contact/sync).
     */
    public function sync(ContactPayload $payload): Contact
    {
        return Contact::fromArray($this->rest->post('contact/sync', $payload->toArray(), idempotent: true)->json()->requiredObject('contact')->raw());
    }

    public function create(ContactPayload $payload): Contact
    {
        return Contact::fromArray($this->rest->post('contacts', $payload->toArray())->json()->requiredObject('contact')->raw());
    }

    public function get(int $id): Contact
    {
        return Contact::fromArray($this->rest->get('contacts/' . $id)->json()->requiredObject('contact')->raw());
    }

    public function findByEmail(string $email): ?Contact
    {
        $contacts = $this->rest->get('contacts', ['email' => $email, 'limit' => 1])->json()->objects('contacts');

        return $contacts === [] ? null : Contact::fromArray($contacts[0]->raw());
    }

    /**
     * Updates only the non-null properties of $payload.
     */
    public function update(int $id, ContactPayload $payload): Contact
    {
        return Contact::fromArray($this->rest->put('contacts/' . $id, $payload->toArray())->json()->requiredObject('contact')->raw());
    }

    /**
     * Merges $source into $destination (POST /contact/merge): lists, tags, automations, deals,
     * notes and activity move to the destination, which keeps its id; the source is deleted. Not
     * reversible.
     *
     * @todo sandbox error answers (assumed: 404 for an unknown contact)
     */
    public function merge(int $source, int $destination): void
    {
        $this->rest->post('contact/merge', ['source' => $source, 'destination' => $destination]);
    }

    public function delete(int $id): void
    {
        $this->rest->delete('contacts/' . $id);
    }

    /**
     * @return Page<Contact>
     */
    public function list(?ListQuery $query = null): Page
    {
        return (new Paginator($this->rest))->page('contacts', 'contacts', $query)->map(Contact::fromArray(...));
    }

    /**
     * @return \Generator<int, Contact>
     */
    public function iterate(?ListQuery $query = null): \Generator
    {
        foreach ((new Paginator($this->rest))->iterate('contacts', 'contacts', $query) as $data) {
            yield Contact::fromArray($data);
        }
    }

    /**
     * Subscribes or unsubscribes the contact; returns the contactList id.
     */
    public function subscribeToList(int $contactId, int $listId, ListStatus $status = ListStatus::Active): int
    {
        return $this->rest->post('contactLists', [
            'contactList' => ['list' => $listId, 'contact' => $contactId, 'status' => $status->value],
        ], idempotent: true)->json()->requiredObject('contactList')->int('id');
    }

    /**
     * Adds a tag to the contact; returns the contactTag id (needed to remove it).
     */
    public function addTag(int $contactId, int $tagId): int
    {
        return $this->rest->post('contactTags', [
            'contactTag' => ['contact' => $contactId, 'tag' => $tagId],
        ], idempotent: true)->json()->requiredObject('contactTag')->int('id');
    }

    public function removeTag(int $contactTagId): void
    {
        $this->rest->delete('contactTags/' . $contactTagId);
    }

    /**
     * @return array<int, int> contactTag id => tag id
     */
    public function tagsOf(int $contactId): array
    {
        $tags = [];
        foreach ($this->rest->get('contacts/' . $contactId . '/contactTags')->json()->objects('contactTags') as $contactTag) {
            $tags[$contactTag->int('id')] = $contactTag->int('tag');
        }

        return $tags;
    }
}
