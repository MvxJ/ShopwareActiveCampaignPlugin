<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Writer;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactClient;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Contact\Consent\NewsletterConsent;
use Mvx\ActiveCampaign\Contact\Request\ContactRequestFactory;
use Mvx\ActiveCampaign\Contact\Tag\ContactTagWriter;
use Mvx\ActiveCampaign\Sync\Engine\RemoteWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Writes one contact; every step is safe to repeat (the remote references are only patched after
 * all steps succeeded):
 *
 *  1. contact: contact/sync (upsert by e-mail). When the e-mail changed since the last write and the
 *     contact id is known, PUT contacts/{id} with the new address instead, so no second contact is
 *     created; when another contact already owns the new address, ours is merged into it (lists
 *     and notes move along). A contact deleted in ActiveCampaign (404) is created again by
 *     contact/sync, with lists and note sent again.
 *  2. lists: contactLists only for statuses that differ from the last sent ones; on withdrawn consent
 *     also every list the contact was last subscribed to.
 *  3. tags (ContactTagWriter): only tags that differ from the plugin's record; tags the plugin did
 *     not add are never removed.
 *  4. note with the link to the customer in the administration, once per contact.
 *
 * Remote references: email (last sent), lists ({list id: status}), tags, noteId.
 */
abstract class AbstractContactWriter implements RemoteWriterInterface
{
    public function __construct(
        private readonly ContactRequestFactory $requests,
        private readonly ContactTagWriter $tags,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private readonly LoggerInterface $logger,
    ) {
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Contact;
    }

    public function write(ActiveCampaignClient $client, SyncStateKey $key, array $payload, ?SyncStateRecord $state): WriteResult
    {
        $request = $this->requests->fromPayload($payload);
        $contacts = $client->contacts();
        $refs = $state === null ? [] : $state->remoteRefs;
        $sentEmail = \is_string($refs['email'] ?? null) ? $refs['email'] : null;
        $remoteId = is_numeric($state?->remoteId) ? (int) $state->remoteId : null;
        $emailChanged = $sentEmail !== null && $sentEmail !== $request->contact->email;

        if ($remoteId === null && $emailChanged) {
            // imported in bulk (no contact id): find the contact by the address sent last
            $remoteId = $contacts->findByEmail($sentEmail)?->id;
        }

        // false when the known contact was gone and a new one was created
        $sameContact = true;
        $contactId = $remoteId !== null && $emailChanged
            ? $this->changeEmail($contacts, $remoteId, $request->contact, $key, $sameContact)
            : $contacts->sync($request->contact)->id;
        if ($remoteId !== null && !$emailChanged && $contactId !== $remoteId) {
            $sameContact = false;
        }
        $known = $sameContact ? self::knownLists($refs['lists'] ?? null) : [];

        $lists = $request->lists;
        if ($request->consent === NewsletterConsent::Withdrawn) {
            foreach ($known as $listId => $status) {
                if ($status === ListStatus::Active->value && !isset($lists[$listId])) {
                    $lists[$listId] = ListStatus::Unsubscribed;
                }
            }
        }
        foreach ($lists as $listId => $status) {
            if (($known[$listId] ?? null) !== $status->value) {
                $contacts->subscribeToList($contactId, (int) $listId, $status);
                $known[$listId] = $status->value;
            }
        }

        $hadTags = $sameContact && \is_array($refs['tags'] ?? null) && $refs['tags'] !== [];
        $tags = $this->tags->apply($client, $key, $contactId, $request->tags, $hadTags ? $refs['tags'] : null);

        $noteId = $sameContact && is_scalar($refs['noteId'] ?? null) ? (string) $refs['noteId'] : null;
        if ($noteId === null && $request->noteUrl !== null) {
            $note = $client->notes()->create([
                'note' => 'Shopware: ' . $request->noteUrl,
                'relid' => $contactId,
                'reltype' => 'Subscriber',
            ]);
            $noteId = is_scalar($note['id'] ?? null) ? (string) $note['id'] : null;
        }

        $patch = [
            'email' => $request->contact->email,
            'lists' => (object) $known,
            'noteId' => $noteId,
        ];
        if ($tags !== [] || $hadTags || \array_key_exists('tags', $refs)) {
            $patch['tags'] = $tags;
        }

        return new WriteResult((string) $contactId, $patch);
    }

    /**
     * A merge keeps the lists and notes (they move to the surviving contact); a contact created
     * again after a 404 has none of them ($sameContact = false).
     */
    private function changeEmail(ContactClient $contacts, int $remoteId, ContactPayload $payload, SyncStateKey $key, bool &$sameContact): int
    {
        try {
            return $contacts->update($remoteId, $payload)->id;
        } catch (NotFoundException) {
            // deleted in ActiveCampaign meanwhile
            $sameContact = false;

            return $contacts->sync($payload)->id;
        } catch (ValidationException $error) {
            if (!self::isDuplicateEmail($error)) {
                throw $error;
            }
            $owner = $contacts->findByEmail($payload->email);
            if ($owner === null || $owner->id === $remoteId) {
                throw $error;
            }
            $contacts->merge($remoteId, $owner->id);
            $this->logger->info('ActiveCampaign contact merged after an e-mail change', [
                'connectionId' => $key->connectionId,
                'entity' => $key->entity->value,
                'entityId' => $key->entityId,
                'mergedContactId' => $remoteId,
                'contactId' => $owner->id,
            ]);

            return $contacts->sync($payload)->id;
        }
    }

    /**
     * @todo sandbox error of PUT contacts/{id} with an address another contact owns (assumed: 422
     *       with an error title like "Email address already exists in the system" or code "duplicate")
     */
    private static function isDuplicateEmail(ValidationException $error): bool
    {
        foreach ([$error->getMessage(), ...$error->getErrorTitles()] as $text) {
            if (preg_match('/duplicate|already exists|in use/i', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, int>
     */
    private static function knownLists(mixed $lists): array
    {
        $known = [];
        foreach (\is_array($lists) ? $lists : [] as $listId => $status) {
            if (is_numeric($status)) {
                $known[(string) $listId] = (int) $status;
            }
        }

        return $known;
    }
}
