<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Further remote erasure of a person in one connection ("forget me"), next to the contacts and
 * e-commerce data of RemoteErasurePlanner. Runs before the local data is removed, so implementations
 * can read the sync state; they only build queue messages, never call ActiveCampaign.
 */
#[AutoconfigureTag(self::TAG)]
interface RemoteErasureStepInterface
{
    public const TAG = 'mvx_active_campaign.privacy.remote_erasure_step';

    /**
     * @return list<AbstractOperationMessage>
     */
    public function messages(string $connectionId, ErasureSubject $subject, ContactDeleteMode $mode): array;
}
