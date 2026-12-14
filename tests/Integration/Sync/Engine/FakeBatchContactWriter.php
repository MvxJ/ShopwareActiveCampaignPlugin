<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync\Engine;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Engine\BatchWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * Batch writer for the contacts of FakeContactProcessor: records the ids of every call, answers
 * the processor's errors per record and a remote id "r-<id>" for the others.
 */
final class FakeBatchContactWriter implements BatchWriterInterface
{
    /** @var list<list<string>> entity ids per writeMany() call */
    public array $calls = [];

    public function __construct(
        private readonly FakeContactProcessor $processor,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Customer;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Contact;
    }

    public function writeMany(ActiveCampaignClient $client, ConnectionEntity $connection, array $records): array
    {
        $this->calls[] = array_map('strval', array_keys($records));
        $results = [];
        foreach ($records as $entityId => $record) {
            $results[(string) $entityId] = $this->processor->errors[$record->key->entityId] ?? new WriteResult('r-' . $record->key->entityId);
        }

        return $results;
    }
}
