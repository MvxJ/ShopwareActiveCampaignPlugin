<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Trigger\Event;

/**
 * ActiveCampaign webhook contact_tag_removed.
 */
final class ContactTagRemovedEvent extends AbstractWebhookFlowEvent
{
    public const EVENT_NAME = 'mvx_active_campaign.contact.tag_removed';

    public static function scalarNames(): array
    {
        return ['tagName', 'source'];
    }

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
