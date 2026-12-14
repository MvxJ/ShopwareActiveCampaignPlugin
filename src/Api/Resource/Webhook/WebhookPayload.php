<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Webhook;

final readonly class WebhookPayload
{
    /**
     * @param list<string> $events e.g. "subscribe", "unsubscribe", "update"
     * @param list<string> $sources e.g. "public", "admin", "api", "system"
     * @param list<array{name: string, value: string, is_signature?: bool}> $headers custom request headers;
     *        a header with is_signature carries the secret of the HMAC-SHA256 signature of the body
     *        (@todo sandbox: shape of the headers and the signature encoding)
     */
    public function __construct(
        public string $name,
        public string $url,
        public array $events,
        public array $sources,
        public int $listId = 0,
        public array $headers = [],
    ) {
    }

    /**
     * @return array{webhook: array<string, mixed>}
     */
    public function toArray(): array
    {
        $webhook = [
            'name' => $this->name,
            'url' => $this->url,
            'events' => $this->events,
            'sources' => $this->sources,
            'listid' => $this->listId,
        ];
        if ($this->headers !== []) {
            $webhook['headers'] = $this->headers;
        }

        return ['webhook' => $webhook];
    }
}
