<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Payload;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Builds the ActiveCampaign payloads of one entity and remote type from the current data. One
 * builder per (entity, remote type); auto-tagged. Use it through PayloadFactory only, which
 * dispatches ActiveCampaignPayloadBuiltEvent and computes the hash.
 *
 * Indexers and queue handlers build the same records and compare hashes, so a builder must read
 * everything it needs itself (batched, no query per record) and only use the id of the connection
 * entity, not its loaded associations.
 */
#[AutoconfigureTag(self::TAG)]
interface PayloadBuilderInterface
{
    public const TAG = 'mvx_active_campaign.sync.payload_builder';

    public function entity(): SyncEntity;

    public function remoteType(): RemoteType;

    /**
     * Module that has to be enabled for the record's sales channel.
     */
    public function module(): Module;

    /**
     * @param list<string> $entityIds hex ids
     *
     * @return array<string, PayloadDraft|SkipReason> keyed by entity id; a missing id means the record is gone
     */
    public function build(array $entityIds, ConnectionEntity $connection, Context $context): array;
}
