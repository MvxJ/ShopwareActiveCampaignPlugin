<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Setup;

use Mvx\ActiveCampaign\Api\Resource\Webhook\Webhook;
use Mvx\ActiveCampaign\Api\Resource\Webhook\WebhookPayload;
use Mvx\ActiveCampaign\Webhook\Security\WebhookSignatureVerifier;
use Mvx\ActiveCampaign\Webhook\Security\WebhookTokenStore;

/**
 * The webhook a connection wants in ActiveCampaign. Sources never include "api": the plugin's own
 * API writes must not come back (loop prevention); changes of other API integrations therefore do
 * not arrive either.
 */
final readonly class WebhookDefinition
{
    public const SOURCES = ['public', 'admin', 'system'];
    public const CONTACT_EVENTS = ['subscribe', 'unsubscribe', 'update', 'bounce', 'contact_tag_added', 'contact_tag_removed'];
    public const CRM_EVENTS = ['deal_update'];

    /**
     * @param list<string> $events
     */
    public function __construct(
        public string $name,
        public string $url,
        public array $events,
        #[\SensitiveParameter]
        public string $token,
    ) {
    }

    public function payload(): WebhookPayload
    {
        return new WebhookPayload($this->name, $this->url, $this->events, self::SOURCES, 0, [[
            'name' => WebhookSignatureVerifier::HEADER,
            'value' => WebhookTokenStore::signingSecret($this->token),
            'is_signature' => true,
        ]]);
    }

    /**
     * Whether a registered webhook matches (the signing secret is blanked in responses and cannot
     * be compared; a new token changes the URL).
     */
    public function matches(Webhook $webhook): bool
    {
        return $webhook->url === $this->url && $webhook->name === $this->name && $webhook->listId === 0
            && self::sorted($webhook->events) === self::sorted($this->events)
            && self::sorted($webhook->sources) === self::sorted(self::SOURCES);
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
