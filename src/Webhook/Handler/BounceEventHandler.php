<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Handler;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Connection\Entity\WebhookBounceAction;
use Mvx\ActiveCampaign\Webhook\Inbound\ContactRecordFinder;
use Mvx\ActiveCampaign\Webhook\Inbound\EchoSuppressor;
use Mvx\ActiveCampaign\Webhook\Inbound\NewsletterStatusApplier;
use Mvx\ActiveCampaign\Webhook\Inbound\RemoteContactStore;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Shopware\Core\Framework\Context;

/**
 * bounce: records the bounce type and time on the remote contact. With the connection option
 * webhook_bounce_action = unsubscribe a hard bounce also unsubscribes the contact's newsletter
 * recipients.
 */
final readonly class BounceEventHandler implements WebhookEventHandlerInterface
{
    public function __construct(
        private ContactRecordFinder $finder,
        private RemoteContactStore $remoteContacts,
        private NewsletterStatusApplier $newsletter,
        private EchoSuppressor $echo,
    ) {
    }

    public function types(): array
    {
        return ['bounce'];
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

        $at = $payload->occurredAt ?? new \DateTimeImmutable();
        $type = mb_substr(mb_strtolower($payload->bounceType ?? 'unknown'), 0, 16);
        $updates = $connection->getWebhookBounceAction() === WebhookBounceAction::Unsubscribe && $type === 'hard'
            ? NewsletterStatusApplier::updates($contact->recipients, NewsletterStatusApplier::OPT_OUT, ['direct', 'optIn', 'notSet'], $at)
            : [];

        $record = function (Context $context) use ($connection, $payload, $contact, $at, $type, $updates): void {
            $this->remoteContacts->change($connection->getId(), (string) $payload->contactId, $contact, $at, static function (array $state) use ($type, $at): array {
                $state['bounceType'] = $type;
                $state['bouncedAt'] = RemoteContactStore::date($at);

                return $state;
            });
            $this->newsletter->write($updates, $context);
        };
        if ($updates === []) {
            $record(Context::createCLIContext());
        } else {
            $this->echo->write($connection, $contact, [], $record);
        }

        return HandlerResult::processed(\count($updates) . ' recipient(s) changed');
    }
}
