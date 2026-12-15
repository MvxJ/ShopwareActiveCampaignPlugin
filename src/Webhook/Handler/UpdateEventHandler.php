<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Handler;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Webhook\Inbound\ChannelConsentWebhookApplier;
use Mvx\ActiveCampaign\Webhook\Inbound\ContactRecordFinder;
use Mvx\ActiveCampaign\Webhook\Inbound\CustomerFieldApplier;
use Mvx\ActiveCampaign\Webhook\Inbound\EchoSuppressor;
use Mvx\ActiveCampaign\Webhook\Inbound\RemoteContactStore;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Shopware\Core\Framework\Context;

/**
 * update: the contact mappings with the direction in or both write the delivered values into the
 * customers of the contact (CustomerFieldApplier); contact[tags] refreshes the tag snapshot. E-mail
 * changes are ignored: the shop owns the login address. An emptied SW_SMS_CONSENT /
 * SW_WHATSAPP_CONSENT withdraws that consent (ChannelConsentWebhookApplier; grants are ignored).
 */
final readonly class UpdateEventHandler implements WebhookEventHandlerInterface
{
    public function __construct(
        private ContactRecordFinder $finder,
        private RemoteContactStore $remoteContacts,
        private CustomerFieldApplier $fields,
        private EchoSuppressor $echo,
        private ?ChannelConsentWebhookApplier $channelConsents = null,
    ) {
    }

    public function types(): array
    {
        return ['update'];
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

        $updates = $this->fields->updates($contact->customerIds, $this->fields->values($connection->getId(), $payload));
        $at = $payload->occurredAt ?? new \DateTimeImmutable();
        $write = function (Context $context) use ($connection, $payload, $contact, $at, $updates): void {
            if ($payload->tags !== null) {
                $this->remoteContacts->change($connection->getId(), (string) $payload->contactId, $contact, $at, static function (array $state) use ($payload): array {
                    $state['tags'] = $payload->tags;

                    return $state;
                });
            }
            $this->fields->write($updates, $context);
        };

        if ($updates === []) {
            $write(Context::createCLIContext());
        } else {
            $this->echo->write($connection, $contact, [], $write);
        }
        $withdrawn = $this->channelConsents?->onUpdate($connection->getId(), $contact, $payload) ?? 0;
        $suffix = $withdrawn > 0 ? ', ' . $withdrawn . ' channel consent(s) withdrawn' : '';

        return HandlerResult::processed(($updates === [] ? 'no field changed' : \count($updates) . ' customer(s) changed') . $suffix);
    }
}
