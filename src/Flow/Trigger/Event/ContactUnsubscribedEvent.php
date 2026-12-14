<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Trigger\Event;

/**
 * ActiveCampaign webhook unsubscribe: the contact unsubscribed from a list (listId "0" or empty: all lists).
 */
final class ContactUnsubscribedEvent extends AbstractWebhookFlowEvent
{
    public const EVENT_NAME = 'mvx_active_campaign.contact.unsubscribed';

    public static function scalarNames(): array
    {
        return ['listId', 'source'];
    }

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
