<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Sends many records at once through an ActiveCampaign bulk API (e.g. bulk_import for contacts).
 * Optional per (entity, remote type); without one the bulk lane sends record by record.
 */
#[AutoconfigureTag(self::TAG)]
interface BulkWriterInterface
{
    public const TAG = 'mvx_active_campaign.sync.bulk_writer';

    public function entity(): SyncEntity;

    public function remoteType(): RemoteType;

    /**
     * @param array<string, array<string, mixed>> $payloads keyed by entity id
     *
     * @return list<BulkSubmission>
     */
    public function submit(ActiveCampaignClient $client, ConnectionEntity $connection, array $payloads): array;

    /**
     * Result of a submitted batch, or null while ActiveCampaign is still processing it.
     *
     * @param list<string> $entityIds
     */
    public function resolve(ActiveCampaignClient $client, string $connectionId, string $batchId, array $entityIds): ?BulkOutcome;
}
