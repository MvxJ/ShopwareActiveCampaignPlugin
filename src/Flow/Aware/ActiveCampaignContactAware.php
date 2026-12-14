<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Aware;

use Shopware\Core\Framework\Event\IsFlowEventAware;

/**
 * Flow events that carry an ActiveCampaign contact (the webhook triggers). The plugin's actions use
 * the contact id directly instead of looking it up by e-mail.
 */
#[IsFlowEventAware]
interface ActiveCampaignContactAware
{
    public const CONTACT_ID = 'mvxAcContactId';
    public const CONNECTION_ID = 'mvxAcConnectionId';

    public function getActiveCampaignContactId(): string;

    public function getActiveCampaignConnectionId(): string;
}
