<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Webhook;

final readonly class WebhookPayload
{
    /**
     * @param list<string> $events e.g. "subscribe", "unsubscribe", "update"
     * @param list<string> $sources e.g. "public", "admin", "api", "system"
     */
    public function __construct(
        public string $name,
        public string $url,
        public array $events,
        public array $sources,
        public int $listId = 0,
    ) {
    }

    /**
     * @return array{webhook: array<string, mixed>}
     */
    public function toArray(): array
    {
        return ['webhook' => [
            'name' => $this->name,
            'url' => $this->url,
            'events' => $this->events,
            'sources' => $this->sources,
            'listid' => $this->listId,
        ]];
    }
}
