<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbound;

use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentFieldProvider;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentSettingsProvider;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentUpdater;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ConsentChannel;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceSource;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Shopware\Core\Framework\Context;

/**
 * Withdrawals of SMS/WhatsApp consents that happened in ActiveCampaign (source activecampaign):
 *
 *  - unsubscribe from the configured SMS list (e.g. a STOP reply): SMS is withdrawn;
 *  - update whose SW_SMS_CONSENT / SW_WHATSAPP_CONSENT value is empty: that channel is withdrawn
 *    (@todo sandbox: ActiveCampaign must deliver the field values in contact[fields]).
 *
 * A grant from ActiveCampaign is never accepted: consent comes only from the shop's own capture.
 * The withdrawal runs outside the echo suppression, so the following sync clears the tag and the
 * list in ActiveCampaign too (the flag is already empty there, so no loop).
 */
final readonly class ChannelConsentWebhookApplier
{
    public function __construct(
        private ChannelConsentSettingsProvider $settings,
        private ChannelConsentFieldProvider $fields,
        private ChannelConsentUpdater $updater,
        private ContactRecordLoader $records,
    ) {
    }

    public function onUnsubscribe(string $connectionId, InboundContact $contact, ?string $listId): int
    {
        $settings = $this->settings->active($connectionId);
        if ($settings === null || $settings->smsListId === null || $listId !== (string) $settings->smsListId || !$settings->offers(ConsentChannel::Sms)) {
            return 0;
        }

        return $this->withdraw($contact, [ConsentChannel::Sms]);
    }

    public function onUpdate(string $connectionId, InboundContact $contact, WebhookPayload $payload): int
    {
        $settings = $this->settings->active($connectionId);
        if ($settings === null || $payload->fields === []) {
            return 0;
        }
        $ids = $this->fields->known($connectionId);
        $withdrawn = [];
        foreach ($settings->channels as $channel) {
            $value = self::value($payload->fields, $channel->flagField(), $ids[$channel->flagField()] ?? null);
            if ($value !== null && trim($value) === '') {
                $withdrawn[] = $channel;
            }
        }

        return $withdrawn === [] ? 0 : $this->withdraw($contact, $withdrawn);
    }

    /**
     * @param list<ConsentChannel> $channels
     */
    private function withdraw(InboundContact $contact, array $channels): int
    {
        $addresses = [];
        foreach ($this->records->load(SyncEntity::Customer, $contact->customerIds) as $customerId => $record) {
            $addresses[$record->salesChannelId . '|' . $record->email] = [$record->salesChannelId, $record->email, (string) $customerId];
        }
        foreach ($contact->recipients as $recipient) {
            $addresses[$recipient['salesChannelId'] . '|' . ContactRecordLoader::normalizeEmail($contact->email)] ??= [$recipient['salesChannelId'], $contact->email, null];
        }
        $changed = 0;
        foreach ($addresses as [$salesChannelId, $email, $customerId]) {
            $changed += \count($this->updater->withdraw($salesChannelId, $email, $customerId, $channels, PreferenceSource::ActiveCampaign->value, null, Context::createCLIContext()));
        }

        return $changed;
    }

    /**
     * @param array<string, string> $fields keyed by field id or personalization tag
     */
    private static function value(array $fields, string $perstag, ?int $fieldId): ?string
    {
        if ($fieldId !== null && \array_key_exists((string) $fieldId, $fields)) {
            return $fields[(string) $fieldId];
        }
        foreach ($fields as $key => $value) {
            if (strcasecmp((string) $key, $perstag) === 0) {
                return $value;
            }
        }

        return null;
    }
}
