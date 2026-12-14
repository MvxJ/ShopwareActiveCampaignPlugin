<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Delete;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Deletes up to MAX_IDS custom object records of one schema by their external ids (Shopware ids).
 */
final readonly class DeleteCustomObjectRecordsMessage extends AbstractOperationMessage
{
    public const MAX_IDS = 50;

    /**
     * @param list<string> $externalIds
     */
    public function __construct(
        string $connectionId,
        public string $schemaId,
        public array $externalIds,
        int $attempt = 0,
    ) {
        if ($externalIds === [] || \count($externalIds) > self::MAX_IDS) {
            throw new \InvalidArgumentException(\sprintf('A delete message carries 1 to %d ids, %d given.', self::MAX_IDS, \count($externalIds)));
        }
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->schemaId, $this->externalIds, $attempt);
    }

    /**
     * Messages for the records, grouped by connection and schema.
     *
     * @param array<string, array<string, list<string>>> $externalIds connection id => schema id => external ids
     *
     * @return list<self>
     */
    public static function chunked(array $externalIds): array
    {
        $messages = [];
        foreach ($externalIds as $connectionId => $bySchema) {
            foreach ($bySchema as $schemaId => $ids) {
                foreach (array_chunk(array_values(array_unique($ids)), self::MAX_IDS) as $chunk) {
                    $messages[] = new self((string) $connectionId, (string) $schemaId, $chunk);
                }
            }
        }

        return $messages;
    }
}
