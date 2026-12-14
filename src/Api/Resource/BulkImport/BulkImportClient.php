<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\BulkImport;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\RateLimit\RateLimitBucket;

/**
 * POST /import/bulk_import: at most 250 contacts and less than 400 000 bytes per request. Larger
 * imports are split into several requests.
 */
final readonly class BulkImportClient
{
    public const MAX_CONTACTS = 250;

    public const MAX_BODY_BYTES = 399_999;

    public function __construct(
        private RestClient $rest,
        private int $maxContacts = self::MAX_CONTACTS,
        private int $maxBodyBytes = self::MAX_BODY_BYTES,
    ) {
    }

    /**
     * @param list<BulkContact> $contacts
     * @param array<string, mixed>|null $callback optional "callback" object of the request
     */
    public function import(array $contacts, bool $excludeAutomations = false, ?array $callback = null): BulkImportResult
    {
        $batchIds = [];
        $messages = [];
        $queued = 0;
        $success = true;

        foreach ($this->chunks($contacts, $excludeAutomations, $callback) as $chunk) {
            $body = $this->body($chunk, $excludeAutomations, $callback);
            $bucket = \count($chunk) === 1 ? RateLimitBucket::BulkImportSingle : RateLimitBucket::BulkImportMulti;
            $json = $this->rest->post('import/bulk_import', $body, idempotent: true, bucket: $bucket)->json();

            $success = $success && $json->bool('success', true);
            $queued += $json->nullableInt('queued_contacts') ?? 0;
            $batchId = $json->nullableString('batchId');
            if ($batchId !== null) {
                $batchIds[] = $batchId;
            }
            $message = $json->nullableString('message');
            if ($message !== null) {
                $messages[] = $message;
            }
        }

        return new BulkImportResult($success, $queued, $batchIds, $messages);
    }

    public function info(string $batchId): BulkImportInfo
    {
        return BulkImportInfo::fromArray($batchId, $this->rest->get('import/info', ['batchId' => $batchId])->data);
    }

    /**
     * @param list<BulkContact> $contacts
     * @param array<string, mixed>|null $callback
     *
     * @return list<non-empty-list<array<string, mixed>>>
     */
    public function chunks(array $contacts, bool $excludeAutomations = false, ?array $callback = null): array
    {
        $overhead = \strlen($this->encode($this->body([], $excludeAutomations, $callback)));
        $chunks = [];
        $chunk = [];
        $size = $overhead;

        foreach ($contacts as $contact) {
            $data = $contact->toArray();
            $contactSize = \strlen($this->encode($data)) + 1; // separating comma
            if ($overhead + $contactSize > $this->maxBodyBytes) {
                throw new \InvalidArgumentException('A single contact exceeds the bulk import size limit.');
            }

            if ($chunk !== [] && (\count($chunk) >= $this->maxContacts || $size + $contactSize > $this->maxBodyBytes)) {
                $chunks[] = $chunk;
                $chunk = [];
                $size = $overhead;
            }

            $chunk[] = $data;
            $size += $contactSize;
        }

        if ($chunk !== []) {
            $chunks[] = $chunk;
        }

        return $chunks;
    }

    /**
     * @param list<array<string, mixed>> $contacts
     * @param array<string, mixed>|null $callback
     *
     * @return array<string, mixed>
     */
    private function body(array $contacts, bool $excludeAutomations, ?array $callback): array
    {
        $body = ['contacts' => $contacts];
        if ($excludeAutomations) {
            $body['exclude_automations'] = true;
        }
        if ($callback !== null) {
            $body['callback'] = $callback;
        }

        return $body;
    }

    /**
     * @param array<mixed> $data
     */
    private function encode(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR);
    }
}
