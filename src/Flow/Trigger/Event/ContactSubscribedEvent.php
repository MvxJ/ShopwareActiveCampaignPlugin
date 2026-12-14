<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Trigger\Event;

/**
 * ActiveCampaign webhook subscribe: the contact subscribed to a list.
 */
final class ContactSubscribedEvent extends AbstractWebhookFlowEvent
{
    public const EVENT_NAME = 'mvx_active_campaign.contact.subscribed';

    public static function scalarNames(): array
    {
        return ['listId', 'source'];
    }

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
