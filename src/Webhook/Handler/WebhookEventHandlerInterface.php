<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Handler;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Applies one kind of webhook event in Shopware. Auto-tagged; selected by the event type. Must be
 * idempotent: compare with the current Shopware state and write nothing when it is equal.
 */
#[AutoconfigureTag(self::TAG)]
interface WebhookEventHandlerInterface
{
    public const TAG = 'mvx_active_campaign.webhook_event_handler';

    /**
     * @return list<string> event types, e.g. "unsubscribe"
     */
    public function types(): array;

    public function handle(WebhookPayload $payload, ConnectionEntity $connection): HandlerResult;
}
