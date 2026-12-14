<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Export;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Shopware\Core\Framework\Context;

/**
 * Live, read-only view of a person in one ActiveCampaign connection for the export: contact, custom
 * field values, lists, tags and the e-commerce ids known from the sync state. An API error ends the
 * part of that connection with an error code; the rest of the export stays.
 */
final readonly class RemoteSubjectReader
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private Redactor $redactor,
    ) {
    }

    /**
     * @param list<string> $contactIds    known contact ids (sync state, local copies)
     * @param list<string> $ecomCustomers e-commerce customer ids from the sync state
     * @param list<string> $ecomOrders    e-commerce order ids from the sync state
     *
     * @return array<string, mixed>
     */
    public function read(string $connectionId, string $email, array $contactIds, array $ecomCustomers, array $ecomOrders): array
    {
        $result = ['connectionId' => $connectionId, 'contact' => null, 'fieldValues' => [], 'lists' => [], 'tags' => [], 'ecomCustomers' => $ecomCustomers, 'ecomOrders' => $ecomOrders, 'error' => null];
        $connection = $this->resolver->get($connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            return ['error' => 'connection_unavailable'] + $result;
        }

        try {
            $client = $this->clients->forConnection($connectionId);
            $contactId = null;
            foreach ($contactIds as $id) {
                if (ctype_digit($id)) {
                    $contactId = (int) $id;
                    break;
                }
            }
            $contact = $contactId !== null ? $client->contacts()->get($contactId) : $client->contacts()->findByEmail($email);
            if ($contact === null) {
                return $result;
            }
            $result['contact'] = ['id' => (string) $contact->id, 'email' => $contact->email, 'firstName' => $contact->firstName, 'lastName' => $contact->lastName, 'phone' => $contact->phone];
            foreach ($client->rest()->get('contacts/' . $contact->id . '/fieldValues')->json()->objects('fieldValues') as $value) {
                $result['fieldValues'][] = ['field' => $value->string('field'), 'value' => $value->nullableString('value')];
            }
            foreach ($client->rest()->get('contacts/' . $contact->id . '/contactLists')->json()->objects('contactLists') as $list) {
                $result['lists'][] = ['list' => $list->string('list'), 'status' => $list->string('status')];
            }
            $result['tags'] = array_values(array_map('strval', $client->contacts()->tagsOf($contact->id)));
        } catch (ActiveCampaignApiException $error) {
            $status = $error->getStatusCode();
            $result['error'] = $status === null || $status === 0 ? 'transport' : 'http_' . $status;
            $result['errorMessage'] = $this->redactor->redactString($error->getMessage());
        } catch (ConnectionUnavailableException) {
            $result['error'] = 'connection_unavailable';
        }

        return $result;
    }
}
