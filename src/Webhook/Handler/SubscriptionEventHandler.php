<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Handler;

use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Contact\Preference\ListPreferenceStatus;
use Mvx\ActiveCampaign\Contact\Preference\ListPreferenceStore;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceSource;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Webhook\Inbound\ChannelConsentWebhookApplier;
use Mvx\ActiveCampaign\Webhook\Inbound\ContactRecordFinder;
use Mvx\ActiveCampaign\Webhook\Inbound\EchoSuppressor;
use Mvx\ActiveCampaign\Webhook\Inbound\InboundContact;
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
 *  - a list the customer can manage (list mapping "customer can manage") changes the list
 *    preference of the contact's addresses instead (source activecampaign): an unsubscribe from one
 *    topic list does not withdraw the newsletter consent, a subscribe does not grant it;
 *  - unsubscribe from the SMS list of the SMS/WhatsApp consents withdraws the SMS consent
 *    (ChannelConsentWebhookApplier);
 *  - no records are created.
 */
final readonly class SubscriptionEventHandler implements WebhookEventHandlerInterface
{
    public function __construct(
        private ContactRecordFinder $finder,
        private RemoteContactStore $remoteContacts,
        private NewsletterStatusApplier $newsletter,
        private EchoSuppressor $echo,
        private ListMappingResolver $lists,
        private ListPreferenceStore $preferences,
        private ContactRecordLoader $records,
        private ?ChannelConsentWebhookApplier $channelConsents = null,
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
        $manageable = $payload->listId !== null && $payload->listId !== '0' && $this->lists->isCustomerManageable($connection->getId(), $payload->listId);
        $consentRecipients = $manageable ? [] : $this->newsletter->consentRecipients($connection->getId(), $contact, $payload->listId);
        if ($manageable) {
            // the preference replaces the newsletter change, see the class comment
        } elseif (!$subscribe) {
            $updates = NewsletterStatusApplier::updates($consentRecipients, NewsletterStatusApplier::OPT_OUT, ['direct', 'optIn', 'notSet'], $at);
        } elseif (\in_array($payload->source ?? '', $connection->getWebhookSubscribeSources(), true)) {
            $updates = NewsletterStatusApplier::updates($consentRecipients, NewsletterStatusApplier::OPT_IN, ['optOut', 'notSet'], $at);
        }

        $refs = $payload->listId !== null && $payload->listId !== '0'
            ? [$payload->listId => ($subscribe ? ListStatus::Active : ListStatus::Unsubscribed)->value]
            : [];
        $this->echo->write($connection, $contact, $refs, function (Context $context) use ($connection, $payload, $contact, $at, $atText, $listKey, $subscribe, $updates, $manageable): void {
            $this->remoteContacts->change($connection->getId(), (string) $payload->contactId, $contact, $at, static function (array $state) use ($payload, $atText, $listKey, $subscribe): array {
                $state['listStatuses'][$listKey] = [
                    'status' => $subscribe ? RemoteContactStore::STATUS_ACTIVE : RemoteContactStore::STATUS_UNSUBSCRIBED,
                    'at' => $atText,
                    'source' => $payload->source,
                ];

                return $state;
            });
            $this->newsletter->write($updates, $context);
            if ($manageable) {
                $this->writePreference($connection->getId(), $contact, (string) $payload->listId, $subscribe ? ListPreferenceStatus::Subscribed : ListPreferenceStatus::Unsubscribed);
            }
        });

        $withdrawn = $subscribe ? 0 : ($this->channelConsents?->onUnsubscribe($connection->getId(), $contact, $payload->listId) ?? 0);

        return HandlerResult::processed(($manageable ? 'list preference changed' : \count($updates) . ' recipient(s) changed') . ($withdrawn > 0 ? ', SMS consent withdrawn' : ''));
    }

    /**
     * Stores the preference for every address of the contact in the connection's sales channels.
     */
    private function writePreference(string $connectionId, InboundContact $contact, string $listId, ListPreferenceStatus $status): void
    {
        $addresses = [];
        foreach ($this->records->load(SyncEntity::Customer, $contact->customerIds) as $customerId => $record) {
            $addresses[$record->salesChannelId . '|' . $record->email] = [$record->salesChannelId, $record->email, (string) $customerId];
        }
        foreach ($contact->recipients as $recipient) {
            $addresses[$recipient['salesChannelId'] . '|' . $contact->email] ??= [$recipient['salesChannelId'], $contact->email, null];
        }
        foreach ($addresses as [$salesChannelId, $email, $customerId]) {
            $this->preferences->save($connectionId, $salesChannelId, $email, $customerId, [$listId => $status], PreferenceSource::ActiveCampaign);
        }
    }
}
