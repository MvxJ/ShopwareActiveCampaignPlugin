<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Type;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A kind of Shopware record sent as ActiveCampaign custom object records: the schema it needs and
 * the Shopware entity whose records become records (one per entity id, externalId = Shopware id).
 *
 * The schema is code defined and versioned: raise version() whenever fields are added, so the
 * provisioner adds them to existing schemas (add-only: fields are never removed or retyped). To send
 * more data, decorate a type, add fields and fill them through ActiveCampaignPayloadBuiltEvent
 * (`fields` of the payload).
 */
#[AutoconfigureTag(self::TAG)]
interface CustomObjectTypeInterface
{
    public const TAG = 'mvx_active_campaign.custom_object.type';

    /**
     * Stable key, used in the settings and the schema state (e.g. wishlist_item).
     */
    public function key(): string;

    public function syncEntity(): SyncEntity;

    public function schema(): SchemaDefinition;

    public function version(): int;
}
