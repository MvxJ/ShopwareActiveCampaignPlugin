<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\GraphQlException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Engine\BatchRecord;
use Mvx\ActiveCampaign\Sync\Engine\BatchWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sends catalog products with `bulkUpsertProducts`: chunks of
 * `mvx_active_campaign.catalog.upsert_batch_size` products (default 50, at most 100), also split
 * before a request body would exceed 400 KB. Upserts are keyed, so a repeated request is safe.
 *
 *  - A GraphQL error of a chunk with more than one product splits it in halves until the failing
 *    product is isolated; only that product fails, the others are synced.
 *  - Rate limits, server and network errors are not split: the chunk and the chunks after it get
 *    the error, the engine requeues or retries them.
 *  - Hidden payloads of products that never reached ActiveCampaign are not sent.
 *  - Remote id: the ActiveCampaign product id of the response (matched by storePrimaryId); without it
 *    the known id is kept, the next upsert works by key anyway.
 */
final readonly class ProductBatchWriter implements BatchWriterInterface
{
    public const MAX_BATCH_SIZE = 100;

    public const MAX_BODY_BYTES = 400_000;

    /** Set in the sync state when a payload was sent; hidden payloads are sent only after it. */
    public const SENT_REF = 'sent';

    public function __construct(
        #[Autowire(param: 'mvx_active_campaign.catalog.upsert_batch_size')]
        private int $batchSize = 50,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Product;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Product;
    }

    public function writeMany(ActiveCampaignClient $client, ConnectionEntity $connection, array $records): array
    {
        $results = [];
        $send = [];
        foreach ($records as $entityId => $record) {
            $entityId = (string) $entityId;
            $wasSent = $record->state?->remoteId !== null || ($record->state?->remoteRefs[self::SENT_REF] ?? false) === true;
            if (($record->payload[ProductMutation::HIDE] ?? false) === true && !$wasSent) {
                $results[$entityId] = new WriteResult(null);

                continue;
            }
            $send[$entityId] = $record;
        }

        $error = null;
        foreach ($this->chunks($send) as $chunk) {
            if ($error !== null) {
                $results += array_fill_keys(array_keys($chunk), $error);

                continue;
            }
            try {
                $results += $this->sendChunk($client, $chunk);
            } catch (\Throwable $e) {
                // not a validation error of one product: this and the following chunks are retried
                $error = $e;
                $results += array_fill_keys(array_keys($chunk), $e);
            }
        }

        return $results;
    }

    /**
     * @param array<string, BatchRecord> $records
     *
     * @return list<non-empty-array<string, BatchRecord>>
     */
    public function chunks(array $records): array
    {
        $size = max(1, min(self::MAX_BATCH_SIZE, $this->batchSize));
        $chunks = [];
        $chunk = [];
        $bytes = 0;
        foreach ($records as $entityId => $record) {
            $length = \strlen(json_encode(ProductMutation::input($record->payload), \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION)) + 1;
            if ($chunk !== [] && (\count($chunk) >= $size || $bytes + $length > self::MAX_BODY_BYTES)) {
                $chunks[] = $chunk;
                $chunk = [];
                $bytes = 0;
            }
            $chunk[(string) $entityId] = $record;
            $bytes += $length;
        }
        if ($chunk !== []) {
            $chunks[] = $chunk;
        }

        return $chunks;
    }

    /**
     * @param non-empty-array<string, BatchRecord> $chunk
     *
     * @return array<string, WriteResult|\Throwable>
     */
    private function sendChunk(ActiveCampaignClient $client, array $chunk): array
    {
        try {
            $remoteIds = ProductMutation::send($client, array_values(array_map(static fn (BatchRecord $record): array => $record->payload, $chunk)));
        } catch (GraphQlException $error) {
            if (\count($chunk) === 1) {
                return [(string) array_key_first($chunk) => $error];
            }
            $half = intdiv(\count($chunk), 2);
            /** @var non-empty-array<string, BatchRecord> $first */
            $first = \array_slice($chunk, 0, $half, true);
            /** @var non-empty-array<string, BatchRecord> $second */
            $second = \array_slice($chunk, $half, null, true);

            return $this->sendChunk($client, $first) + $this->sendChunk($client, $second);
        }

        $results = [];
        foreach ($chunk as $entityId => $record) {
            $primaryId = $record->payload['storePrimaryId'] ?? null;
            $primaryId = strtolower(\is_string($primaryId) ? $primaryId : (string) $entityId);
            $results[(string) $entityId] = new WriteResult($remoteIds[$primaryId] ?? null, [self::SENT_REF => true]);
        }

        return $results;
    }
}
