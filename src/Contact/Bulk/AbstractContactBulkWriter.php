<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Bulk;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\InvalidResponseException;
use Mvx\ActiveCampaign\Api\Resource\BulkImport\BulkContact;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Contact\Request\ContactRequestFactory;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Contact\Tag\ContactTagCollector;
use Mvx\ActiveCampaign\Contact\Tag\ContactTagWriter;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;
use Mvx\ActiveCampaign\Sync\Engine\BulkEligibilityInterface;
use Mvx\ActiveCampaign\Sync\Engine\BulkOutcome;
use Mvx\ActiveCampaign\Sync\Engine\BulkSubmission;
use Mvx\ActiveCampaign\Sync\Engine\BulkWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Historical import of contacts through POST /import/bulk_import: one request (batch) per 250
 * contacts or 400 kB, automations excluded by default (parameter
 * mvx_active_campaign.contacts.bulk_exclude_automations), so an import does not start welcome
 * automations for every customer.
 *
 * GET /import/info reports successes by contact id and failures by e-mail address only: failed rows
 * are matched by address, every other record of a completed batch counts as synced without a
 * contact id (the next live write finds the contact by e-mail). The note is not created by a bulk
 * import; list statuses are sent again by the next live write. Tags are added by the import;
 * contacts with tags applied before are written record by record (removals).
 */
abstract class AbstractContactBulkWriter implements BulkWriterInterface, BulkEligibilityInterface
{
    public function __construct(
        private readonly ContactRequestFactory $requests,
        private readonly ContactRecordLoader $loader,
        private readonly ContactTagCollector $tags,
        #[Autowire(param: 'mvx_active_campaign.contacts.bulk_exclude_automations')]
        private readonly bool $excludeAutomations = true,
    ) {
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Contact;
    }

    /**
     * bulk_import adds tags but cannot remove them: a contact the plugin already tagged is written
     * record by record.
     */
    public function acceptsBulk(array $payload, ?SyncStateRecord $state): bool
    {
        return ContactTagWriter::parse($state?->remoteRefs['tags'] ?? null) === [];
    }

    public function submit(ActiveCampaignClient $client, ConnectionEntity $connection, array $payloads): array
    {
        $entityIds = [];
        $contacts = [];
        foreach ($payloads as $entityId => $payload) {
            $entityIds[] = (string) $entityId;
            $contacts[] = $this->requests->fromPayload($payload)->toBulkContact();
        }

        $import = $client->bulkImport();
        $submissions = [];
        $offset = 0;
        foreach ($import->chunks($contacts, $this->excludeAutomations) as $chunk) {
            $size = \count($chunk);
            /** @var list<BulkContact> $chunkContacts */
            $chunkContacts = \array_slice($contacts, $offset, $size);
            $result = $import->import($chunkContacts, $this->excludeAutomations);
            $batchId = $result->batchIds[0] ?? null;
            if ($batchId === null) {
                throw new InvalidResponseException('The bulk import returned no batch id: ' . implode(' ', $result->messages));
            }
            $submissions[] = new BulkSubmission($batchId, \array_slice($entityIds, $offset, $size));
            $offset += $size;
        }

        return $submissions;
    }

    /**
     * @todo sandbox status values and list contents of GET /import/info (documented: status
     *       waiting|claimed|active|completed|failed|interrupted or false, success = contact ids,
     *       failure = e-mail addresses)
     */
    public function resolve(ActiveCampaignClient $client, string $connectionId, string $batchId, array $entityIds): ?BulkOutcome
    {
        $raw = $client->bulkImport()->info($batchId)->raw;
        $status = $raw['status'] ?? null;
        $status = \is_string($status) ? strtolower($status) : null;
        if (!\in_array($status, ['completed', 'failed', 'interrupted'], true)) {
            return null;
        }

        $failedEmails = [];
        foreach (\is_array($raw['failure'] ?? null) ? $raw['failure'] : [] as $email) {
            if (\is_string($email)) {
                $failedEmails[ContactRecordLoader::normalizeEmail($email)] = true;
            }
        }

        $synced = [];
        $failed = [];
        $records = $this->loader->load($this->entity(), $entityIds);
        $plans = $status === 'completed' ? $this->tags->collect($records, $connectionId, Context::createCLIContext()) : [];
        foreach ($records as $entityId => $record) {
            if (isset($failedEmails[$record->email])) {
                $failed[$entityId] = 'ActiveCampaign rejected the row of ' . $record->email . ' in bulk batch ' . $batchId . '.';
            } elseif ($status === 'completed') {
                $refs = ['email' => $record->email];
                if (isset($plans[$entityId]) && $plans[$entityId]->add !== []) {
                    $refs['tags'] = self::bulkTagRefs($plans[$entityId], $this->tags->prefix($connectionId));
                }
                $synced[$entityId] = new WriteResult(null, $refs);
            }
        }

        // records of failed or interrupted batches that were not reported are retried with backoff
        return new BulkOutcome($synced, $failed);
    }

    /**
     * Tags added by bulk_import (planned again from the current data, ids unknown). It cannot tell
     * whether a tag was already on the contact: only tags with the connection's (non-empty) prefix
     * count as the plugin's own and may be removed later; others are never removed.
     *
     * @return list<array{n: string, id: null, ct: null, own: bool}>
     */
    private static function bulkTagRefs(TagPlan $plan, string $prefix): array
    {
        $prefix = TagPlan::key($prefix);

        return array_map(static fn (string $name): array => [
            'n' => TagPlan::key($name),
            'id' => null,
            'ct' => null,
            'own' => $prefix !== '' && str_starts_with(TagPlan::key($name), $prefix),
        ], $plan->add);
    }
}
