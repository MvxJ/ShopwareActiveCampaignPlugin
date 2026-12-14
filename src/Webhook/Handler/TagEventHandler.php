<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Handler;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Webhook\Inbound\ContactRecordFinder;
use Mvx\ActiveCampaign\Webhook\Inbound\RemoteContactStore;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;

/**
 * contact_tag_added / contact_tag_removed: updates the tag names of the remote contact (as
 * ActiveCampaign sends them). Nothing is written to customer tags; Rule Builder conditions read
 * customer.activeCampaignRemoteContacts. A delivered contact[tags] list replaces the snapshot.
 */
final readonly class TagEventHandler implements WebhookEventHandlerInterface
{
    public function __construct(
        private ContactRecordFinder $finder,
        private RemoteContactStore $remoteContacts,
    ) {
    }

    public function types(): array
    {
        return ['contact_tag_added', 'contact_tag_removed'];
    }

    public function handle(WebhookPayload $payload, ConnectionEntity $connection): HandlerResult
    {
        if ($payload->contactId === null) {
            return HandlerResult::ignored(HandlerResult::NO_CONTACT_ID);
        }
        $contact = $this->finder->find($connection->getId(), $payload->contactId, $payload->email);
        if ($contact === null) {
            return HandlerResult::ignored(HandlerResult::UNKNOWN_CONTACT);
        }

        $added = $payload->type === 'contact_tag_added';
        $this->remoteContacts->change($connection->getId(), $payload->contactId, $contact, $payload->occurredAt ?? new \DateTimeImmutable(), static function (array $state) use ($payload, $added): array {
            $tags = $payload->tags ?? $state['tags'] ?? [];
            if ($payload->tag !== null) {
                $tags = array_values(array_filter($tags, static fn (string $tag): bool => mb_strtolower($tag) !== mb_strtolower((string) $payload->tag)));
                if ($added) {
                    $tags[] = $payload->tag;
                }
            }
            $state['tags'] = array_values(array_unique($tags));

            return $state;
        });

        return HandlerResult::processed();
    }
}
