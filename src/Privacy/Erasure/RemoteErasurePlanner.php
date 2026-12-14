<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactMessage;
use Mvx\ActiveCampaign\Ecom\Delete\DeleteEcomRecordMessage;
use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;

/**
 * Queue messages that erase a person in one ActiveCampaign connection, from the sync state read before
 * the local data is removed:
 *
 *  - delete: contacts, e-commerce customers and e-commerce orders are deleted;
 *  - anonymize: contacts and e-commerce customers get the placeholder address, orders stay;
 *  - keep: nothing is sent.
 *
 * CRM accounts and deals are not changed (documented in docs/privacy.md).
 */
final class RemoteErasurePlanner
{
    /**
     * @param list<SyncStateRecord> $states    states of the person's records in the connection
     * @param list<string>          $contactIds further contact ids (local copy of remote contacts)
     *
     * @return list<AbstractOperationMessage>
     */
    public static function plan(string $connectionId, array $states, array $contactIds, ContactDeleteMode $mode, string $seed): array
    {
        if ($mode === ContactDeleteMode::Keep) {
            return [];
        }
        /** @var array<string, array{lists: list<string>, noteId: ?string}> $contacts */
        $contacts = [];
        foreach ($contactIds as $contactId) {
            if (is_numeric($contactId)) {
                $contacts[$contactId] = ['lists' => [], 'noteId' => null];
            }
        }
        $ecomCustomers = [];
        $orders = [];
        foreach ($states as $state) {
            if ($state->connectionId !== $connectionId || !is_numeric($state->remoteId)) {
                continue;
            }
            $remoteId = $state->remoteId;
            if ($state->remoteType === RemoteType::Contact) {
                $known = $contacts[$remoteId] ?? ['lists' => [], 'noteId' => null];
                $lists = \is_array($state->remoteRefs['lists'] ?? null) ? array_map('strval', array_keys($state->remoteRefs['lists'])) : [];
                $noteId = $state->remoteRefs['noteId'] ?? null;
                $contacts[$remoteId] = [
                    'lists' => array_values(array_unique([...$known['lists'], ...$lists])),
                    'noteId' => is_scalar($noteId) ? (string) $noteId : $known['noteId'],
                ];
            } elseif ($state->remoteType === RemoteType::EcomCustomer) {
                $ecomCustomers[$remoteId] = true;
            } elseif ($state->remoteType === RemoteType::EcomOrder && ($state->remoteRefs['deleted'] ?? false) !== true) {
                $orders[$remoteId] = true;
            }
        }

        $messages = [];
        if ($mode === ContactDeleteMode::Delete) {
            foreach (array_keys($contacts) as $contactId) {
                $messages[] = new DeleteContactMessage($connectionId, (string) $contactId);
            }
            foreach (array_keys($ecomCustomers) as $customerId) {
                $messages[] = new DeleteEcomRecordMessage($connectionId, DeleteEcomRecordMessage::CUSTOMER, (string) $customerId);
            }
            foreach (array_keys($orders) as $orderId) {
                $messages[] = new DeleteEcomRecordMessage($connectionId, DeleteEcomRecordMessage::ORDER, (string) $orderId);
            }

            return $messages;
        }

        $ecomIds = array_map('strval', array_keys($ecomCustomers));
        foreach ($contacts as $contactId => $contact) {
            $messages[] = new AnonymizeRemoteDataMessage($connectionId, $seed, (string) $contactId, $contact['lists'], $contact['noteId'], array_shift($ecomIds));
        }
        foreach ($ecomIds as $ecomId) {
            $messages[] = new AnonymizeRemoteDataMessage($connectionId, $seed, null, [], null, $ecomId);
        }

        return $messages;
    }
}
