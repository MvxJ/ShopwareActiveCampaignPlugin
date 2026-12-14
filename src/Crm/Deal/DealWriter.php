<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Deal;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Resource\Crud\CrudResourceType;
use Mvx\ActiveCampaign\Crm\Account\AccountResolver;
use Mvx\ActiveCampaign\Crm\Account\AccountWriter;
use Mvx\ActiveCampaign\Crm\Contact\CrmContactResolver;
use Mvx\ActiveCampaign\Crm\Settings\DealStatus;
use Mvx\ActiveCampaign\Sync\Engine\RemoteWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Clock\ClockInterface;

/**
 * Writes the deal of an order, safe to repeat:
 *
 *  1. a new deal: contact (CrmContactResolver), the company's account (AccountResolver), then
 *     POST deals with the stage of a create_deal flow action, else the mapped stage, else the default stage and status (else open), owner and
 *     the mapped custom fields;
 *  2. a known deal: PUT only what changed since the last write: stage and status only when the
 *     *mapped* stage or status differs from the last one sent (a deal a sales rep moved by hand is
 *     not moved back by unrelated order edits), the value when the amount changed, the fields when
 *     they changed. Title and owner are set on creation only. 404: the deal was deleted in
 *     ActiveCampaign; it is recorded as `deleted` and never created again;
 *  3. once: the customer comment as a deal note, and the follow-up task when the order reached the
 *     task threshold (assignee: the configured user, else the deal owner).
 *
 * Steps done before an error are saved (patchRemoteRefs), so a retry neither creates a second deal
 * nor a second note or task. Remote references: `dealId`, `sentStage`, `sentStatus`, `sentValue`,
 * `fieldsHash`, `contactId`, `accountId`, `noteId`, `taskId`, `deleted`.
 *
 * @todo sandbox whether `owner` may be omitted (assumed: ActiveCampaign uses the API user)
 * @todo sandbox `ownerType: deal` and `duedate` format of dealTasks
 */
final readonly class DealWriter implements RemoteWriterInterface
{
    public function __construct(
        private CrmContactResolver $contacts,
        private AccountResolver $accounts,
        private SyncStateStore $store,
        private ClockInterface $clock,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Order;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Deal;
    }

    public function write(ActiveCampaignClient $client, SyncStateKey $key, array $payload, ?SyncStateRecord $state): WriteResult
    {
        $refs = $state->remoteRefs ?? [];
        $dealId = is_numeric($state?->remoteId) ? (int) $state->remoteId : (is_numeric($refs['dealId'] ?? null) ? (int) $refs['dealId'] : null);
        if (($refs['deleted'] ?? false) === true) {
            return new WriteResult($dealId === null ? null : (string) $dealId);
        }

        $patch = [];
        try {
            $fields = \is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
            $fieldsHash = $fields === [] ? null : md5((string) json_encode($fields));
            $stage = self::id($payload['stage'] ?? null);
            $status = DealStatus::tryFrom(\is_string($payload['status'] ?? null) ? $payload['status'] : '');
            $value = \is_int($payload['value'] ?? null) ? $payload['value'] : 0;

            if ($dealId === null) {
                $dealId = $this->create($client, $key, $payload, $stage, $status, $fields, $patch);
            } else {
                $changes = [];
                if ($stage !== null && $stage !== ($refs['sentStage'] ?? null)) {
                    $changes['stage'] = $stage;
                    $patch['sentStage'] = $stage;
                }
                if ($status !== null && $status->value !== ($refs['sentStatus'] ?? null)) {
                    $changes['status'] = $status->apiValue();
                    $patch['sentStatus'] = $status->value;
                }
                if ($value !== ($refs['sentValue'] ?? null)) {
                    $changes['value'] = $value;
                    $patch['sentValue'] = $value;
                }
                if ($fieldsHash !== ($refs['fieldsHash'] ?? null) && $fields !== []) {
                    $changes['fields'] = AccountWriter::fields($fields);
                }
                if ($changes !== []) {
                    try {
                        $client->deals()->update($dealId, $changes);
                    } catch (NotFoundException) {
                        return new WriteResult((string) $dealId, ['deleted' => true]);
                    }
                }
            }
            $patch['fieldsHash'] = $fieldsHash;

            $note = \is_string($payload['note'] ?? null) ? $payload['note'] : null;
            if ($note !== null && !isset($refs['noteId'])) {
                $created = $client->notes()->create(['note' => $note, 'relid' => $dealId, 'reltype' => 'Deal']);
                $patch['noteId'] = is_numeric($created['id'] ?? null) ? (string) $created['id'] : '0';
            }
            $task = \is_array($payload['task'] ?? null) ? $payload['task'] : null;
            if ($task !== null && !isset($refs['taskId'])) {
                $patch['taskId'] = (string) $this->createTask($client, $dealId, $task, self::id($payload['owner'] ?? null));
            }
        } catch (\Throwable $error) {
            if ($patch !== []) {
                $this->store->patchRemoteRefs($key, $patch);
            }

            throw $error;
        }

        return new WriteResult((string) $dealId, $patch);
    }

    /**
     * @param array<mixed> $task {title, dueDays, assignee, type}
     */
    public function createTask(ActiveCampaignClient $client, int $dealId, array $task, ?string $owner): int
    {
        $type = self::id($task['type'] ?? null) ?? $this->firstTaskType($client);
        $dueDays = \is_int($task['dueDays'] ?? null) ? $task['dueDays'] : 2;
        $due = \DateTimeImmutable::createFromInterface($this->clock->now())->modify('+' . $dueDays . ' days');
        $assignee = self::id($task['assignee'] ?? null) ?? $owner;
        $created = $client->tasks()->create(array_filter([
            'title' => \is_string($task['title'] ?? null) ? $task['title'] : 'Follow up',
            'note' => \is_string($task['note'] ?? null) ? $task['note'] : null,
            'ownerType' => 'deal',
            'relid' => $dealId,
            'status' => 0,
            'duedate' => $due->format(\DATE_ATOM),
            'dealTasktype' => $type,
            'assignee' => $assignee,
        ], static fn (mixed $value): bool => $value !== null));

        return is_numeric($created['id'] ?? null) ? (int) $created['id'] : 0;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<mixed>         $fields
     * @param array<string, mixed> $patch
     */
    private function create(ActiveCampaignClient $client, SyncStateKey $key, array $payload, ?string $stage, ?DealStatus $status, array $fields, array &$patch): int
    {
        $customerId = \is_string($payload['customerId'] ?? null) ? $payload['customerId'] : null;
        $contactId = $this->contacts->resolve($client, $key->connectionId, $customerId, \is_string($payload['email'] ?? null) ? $payload['email'] : '');
        $patch['contactId'] = (string) $contactId;
        $company = \is_array($payload['company'] ?? null) ? $payload['company'] : null;
        $accountId = null;
        if ($company !== null && \is_string($company['name'] ?? null)) {
            $accountId = $this->accounts->resolve($client, $key->connectionId, $company['name'], \is_string($company['vatId'] ?? null) ? $company['vatId'] : null);
            $patch['accountId'] = (string) $accountId;
        }
        // the stage of a flow's create_deal action, else the mapped one, else the default stage
        $initialStage = self::id($payload['forcedStageId'] ?? null) ?? $stage ?? self::id($payload['defaultStageId'] ?? null);
        $status ??= DealStatus::Open;
        $value = \is_int($payload['value'] ?? null) ? $payload['value'] : 0;

        $deal = $client->deals()->create(array_filter([
            'title' => \is_string($payload['title'] ?? null) ? $payload['title'] : 'Order',
            'value' => $value,
            'currency' => \is_string($payload['currency'] ?? null) ? $payload['currency'] : 'eur',
            'group' => self::id($payload['pipelineId'] ?? null),
            'stage' => $initialStage,
            'owner' => self::id($payload['owner'] ?? null),
            'contact' => (string) $contactId,
            'account' => $accountId === null ? null : (string) $accountId,
            'status' => $status->apiValue(),
            'fields' => $fields === [] ? null : AccountWriter::fields($fields),
        ], static fn (mixed $value): bool => $value !== null));
        $dealId = is_numeric($deal['id'] ?? null) ? (int) $deal['id'] : throw new \UnexpectedValueException('ActiveCampaign returned a deal without id.');
        // the mapped stage counts as sent, so a later change of the mapping moves the deal
        $patch += ['dealId' => (string) $dealId, 'sentStage' => $stage ?? $initialStage, 'sentStatus' => $status->value, 'sentValue' => $value];

        return $dealId;
    }

    private function firstTaskType(ActiveCampaignClient $client): ?string
    {
        foreach ($client->resource(CrudResourceType::TaskTypes)->list(new ListQuery(1))->items as $type) {
            if (\is_array($type) && is_numeric($type['id'] ?? null)) {
                return (string) $type['id'];
            }
        }

        return null;
    }

    private static function id(mixed $value): ?string
    {
        return is_numeric($value) && (int) $value > 0 ? (string) (int) $value : null;
    }
}
