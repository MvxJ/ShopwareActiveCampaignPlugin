<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Optional, instead of a RemoteWriterInterface: sends all records of one message that passed the
 * gate, change detection and lock in as few calls as the API allows (e.g. bulkUpsertProducts).
 * One writer per (entity, remote type); auto-tagged.
 *
 * Contract: same as RemoteWriterInterface (safe to repeat). Every given record gets a result: a
 * WriteResult, or the error of that record (an ActiveCampaignApiException decides about retries; a
 * RateLimitedException requeues the record). Records whose call was not made because an earlier
 * call was rate limited get that RateLimitedException.
 */
#[AutoconfigureTag(self::TAG)]
interface BatchWriterInterface
{
    public const TAG = 'mvx_active_campaign.sync.batch_writer';

    public function entity(): SyncEntity;

    public function remoteType(): RemoteType;

    /**
     * @param non-empty-array<string, BatchRecord> $records keyed by entity id
     *
     * @return array<string, WriteResult|\Throwable> keyed by entity id
     */
    public function writeMany(ActiveCampaignClient $client, ConnectionEntity $connection, array $records): array;
}
