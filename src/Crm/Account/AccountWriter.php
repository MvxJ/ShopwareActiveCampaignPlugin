<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Account;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Crm\Contact\CrmContactResolver;
use Mvx\ActiveCampaign\Sync\Engine\RemoteWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;

/**
 * Writes the account of a B2B customer, safe to repeat: the company's account (AccountResolver,
 * created once under a lock), the mapped custom fields when they differ from the last ones sent,
 * and the link of the customer's contact (accountContacts; 422 = already linked). The account name
 * is only set on creation. Remote references: `accountId`, `accountContactId`, `contactId`, `fieldsHash`.
 *
 * @todo sandbox the error ActiveCampaign returns for a contact that is already linked
 */
final readonly class AccountWriter implements RemoteWriterInterface
{
    public function __construct(
        private AccountResolver $accounts,
        private CrmContactResolver $contacts,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Customer;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Account;
    }

    public function write(ActiveCampaignClient $client, SyncStateKey $key, array $payload, ?SyncStateRecord $state): WriteResult
    {
        $account = \is_array($payload['account'] ?? null) ? $payload['account'] : [];
        $name = \is_string($account['name'] ?? null) ? $account['name'] : '';
        $vatId = \is_string($account['vatId'] ?? null) ? $account['vatId'] : null;
        $fields = \is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
        $refs = $state->remoteRefs ?? [];

        $accountId = $this->accounts->resolve($client, $key->connectionId, $name, $vatId);
        $fieldsHash = $fields === [] ? null : md5((string) json_encode($fields));
        $sameAccount = ($refs['accountId'] ?? null) === (string) $accountId;
        if ($fieldsHash !== null && (!$sameAccount || ($refs['fieldsHash'] ?? null) !== $fieldsHash)) {
            try {
                $client->crmAccounts()->update($accountId, ['fields' => self::fields($fields)]);
            } catch (NotFoundException $e) {
                // deleted in ActiveCampaign: the next attempt creates the account again
                $this->accounts->forget($key->connectionId, $accountId);

                throw $e;
            }
        }

        $patch = ['accountId' => (string) $accountId, 'fieldsHash' => $fieldsHash];
        if (!$sameAccount || !isset($refs['accountContactId'])) {
            $contactId = $this->contacts->resolve($client, $key->connectionId, $key->entityId, \is_string($payload['email'] ?? null) ? $payload['email'] : '');
            try {
                $link = $client->accountContacts()->create(['contact' => $contactId, 'account' => $accountId]);
                $patch['accountContactId'] = is_numeric($link['id'] ?? null) ? (string) $link['id'] : '0';
            } catch (ValidationException) {
                $patch['accountContactId'] = '0';
            }
            $patch['contactId'] = (string) $contactId;
        }

        return new WriteResult((string) $accountId, $patch);
    }

    /**
     * @param array<mixed> $fields field id => value
     *
     * @return list<array{customFieldId: int, fieldValue: string}>
     */
    public static function fields(array $fields): array
    {
        $result = [];
        foreach ($fields as $id => $value) {
            $result[] = ['customFieldId' => (int) $id, 'fieldValue' => \is_scalar($value) ? (string) $value : ''];
        }

        return $result;
    }
}
