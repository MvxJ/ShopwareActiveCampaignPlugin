<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Trigger\Event;

/**
 * ActiveCampaign webhook contact_tag_added. Tags added by the plugin itself (api source) never arrive.
 */
final class ContactTagAddedEvent extends AbstractWebhookFlowEvent
{
    public const EVENT_NAME = 'mvx_active_campaign.contact.tag_added';

    public static function scalarNames(): array
    {
        return ['tagName', 'source'];
    }

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
