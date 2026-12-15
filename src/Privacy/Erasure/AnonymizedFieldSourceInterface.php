<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Further ActiveCampaign custom fields that are blanked when a contact is anonymised, next to the
 * mapped fields (e.g. the coupon fields SW_COUPON_*). Auto-tagged.
 */
#[AutoconfigureTag(self::TAG)]
interface AnonymizedFieldSourceInterface
{
    public const TAG = 'mvx_active_campaign.privacy.anonymized_field_source';

    /**
     * @return list<int> ActiveCampaign field ids
     */
    public function fieldIds(string $connectionId): array;
}
