<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Retention;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;

/**
 * Webhook inbox: processed and ignored events after 7 days, failed events after webhookRetentionDays.
 */
final readonly class WebhookEventPruner implements RetentionPrunerInterface
{
    public function __construct(
        private WebhookEventStore $store,
        private RetentionSettings $settings,
    ) {
    }

    public function name(): string
    {
        return 'webhook_events';
    }

    public function prune(\DateTimeImmutable $now): int
    {
        return $this->store->prune($now, $this->settings->days(ConfigKey::WEBHOOK_RETENTION_DAYS));
    }
}
