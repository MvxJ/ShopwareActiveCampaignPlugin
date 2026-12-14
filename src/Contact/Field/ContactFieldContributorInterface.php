<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Field;

use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Adds custom field values to contact payloads (extension point of the field mapping). Auto-tagged;
 * contributors run by descending priority of the tag, a later contributor overrides the value of
 * an earlier one for the same field.
 *
 * Values are part of the payload hash, so a contributor must read everything itself from the
 * records and the connection id (batched, no query per record) and return the same values for the
 * same data.
 */
#[AutoconfigureTag(self::TAG)]
interface ContactFieldContributorInterface
{
    public const TAG = 'mvx_active_campaign.contact.field_contributor';

    /**
     * @param array<string, ContactRecord> $records keyed by entity id
     *
     * @return array<string, array<int, string>> ActiveCampaign field id => value, keyed by entity id
     */
    public function contribute(array $records, string $connectionId, Context $context): array;
}
