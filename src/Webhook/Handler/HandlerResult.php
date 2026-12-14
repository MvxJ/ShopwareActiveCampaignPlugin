<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Handler;

use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStatus;

final readonly class HandlerResult
{
    public const UNKNOWN_CONTACT = 'unknown_contact';
    public const STALE = 'stale';
    public const NO_CONTACT_ID = 'no_contact_id';

    private function __construct(
        public WebhookEventStatus $status,
        public ?string $reason = null,
    ) {
    }

    public static function processed(?string $note = null): self
    {
        return new self(WebhookEventStatus::Processed, $note);
    }

    public static function ignored(string $reason): self
    {
        return new self(WebhookEventStatus::Ignored, $reason);
    }
}
