<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Handler;

use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Webhook\Inbound\ContactRecordFinder;
use Mvx\ActiveCampaign\Webhook\Inbound\EchoSuppressor;
use Mvx\ActiveCampaign\Webhook\Inbound\NewsletterStatusApplier;
use Mvx\ActiveCampaign\Webhook\Inbound\RemoteContactStore;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Shopware\Core\Framework\Context;

/**
 * subscribe and unsubscribe:
 *
 *  - the list status is recorded on the remote contact (an event older than the recorded one is
 *    ignored as stale);
 *  - unsubscribe from a consent list: the contact's newsletter recipients become optOut;
 *  - subscribe to a consent list from one of the connection's subscribe sources (default: public,
 *    the contact itself on an ActiveCampaign form): optOut or notSet recipients become optIn with
 *    the event time as confirmation time; other sources only record the status (GDPR);
 *  - no records are created.
 */
final readonly class SubscriptionEventHandler implements WebhookEventHandlerInterface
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
        return ['subscribe', 'unsubscribe'];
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

        $subscribe = $payload->type === 'subscribe';
        $at = $payload->occurredAt ?? new \DateTimeImmutable();
        $atText = RemoteContactStore::date($at);
        $listKey = $payload->listId ?? '0';
        $recorded = $this->remoteContacts->listStatuses($connection->getId(), $payload->contactId)[$listKey]['at'] ?? null;
        if ($recorded !== null && $recorded > $atText) {
            return HandlerResult::ignored(HandlerResult::STALE);
        }

        $updates = [];
        $consentRecipients = $this->newsletter->consentRecipients($connection->getId(), $contact, $payload->listId);
        if (!$subscribe) {
            $updates = NewsletterStatusApplier::updates($consentRecipients, NewsletterStatusApplier::OPT_OUT, ['direct', 'optIn', 'notSet'], $at);
        } elseif (\in_array($payload->source ?? '', $connection->getWebhookSubscribeSources(), true)) {
            $updates = NewsletterStatusApplier::updates($consentRecipients, NewsletterStatusApplier::OPT_IN, ['optOut', 'notSet'], $at);
        }

        $refs = $payload->listId !== null && $payload->listId !== '0'
            ? [$payload->listId => ($subscribe ? ListStatus::Active : ListStatus::Unsubscribed)->value]
            : [];
        $this->echo->write($connection, $contact, $refs, function (Context $context) use ($connection, $payload, $contact, $at, $atText, $listKey, $subscribe, $updates): void {
            $this->remoteContacts->change($connection->getId(), (string) $payload->contactId, $contact, $at, static function (array $state) use ($payload, $atText, $listKey, $subscribe): array {
                $state['listStatuses'][$listKey] = [
                    'status' => $subscribe ? RemoteContactStore::STATUS_ACTIVE : RemoteContactStore::STATUS_UNSUBSCRIBED,
                    'at' => $atText,
                    'source' => $payload->source,
                ];

                return $state;
            });
            $this->newsletter->write($updates, $context);
        });

        return HandlerResult::processed(\count($updates) . ' recipient(s) changed');
    }
}
