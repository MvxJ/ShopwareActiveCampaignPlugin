<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Sends one record to ActiveCampaign. One writer per (entity, remote type); auto-tagged.
 *
 * Contract: write() must be safe to repeat with the same payload (upsert, or look the object up by
 * its external id before creating it when $state has no remote id). Errors are thrown as
 * ActiveCampaignApiException; the engine records them and decides about retries.
 */
#[AutoconfigureTag(self::TAG)]
interface RemoteWriterInterface
{
    public const TAG = 'mvx_active_campaign.sync.remote_writer';

    public function entity(): SyncEntity;

    public function remoteType(): RemoteType;

    /**
     * @param array<string, mixed> $payload
     */
    public function write(ActiveCampaignClient $client, SyncStateKey $key, array $payload, ?SyncStateRecord $state): WriteResult;
}
