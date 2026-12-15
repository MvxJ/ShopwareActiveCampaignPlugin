<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Contact\Phone\PhoneNormalizer;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Phone number and SMS/WhatsApp consent parts of contact payloads, one query per batch:
 *
 *  - phone: the number of a granted consent, else the record's own number (billing address), both
 *    in E.164; a number that cannot be normalised is not sent (debug log phone_unnormalizable);
 *  - fields (feature active, fields created): SW_*_CONSENT = "granted" and SW_*_CONSENT_DATE for a
 *    granted consent, "" and the withdrawal date for a withdrawn one; without a consent row the
 *    fields are not sent, so a value ActiveCampaign owns is never touched and the flag is never set
 *    without consent;
 *  - SMS list (optional, experimental): active on grant (only with a phone), unsubscribed on
 *    withdrawal;
 *  - tags sw-sms-consent / sw-whatsapp-consent while granted (removed with the plugin's tag sync).
 */
final readonly class ChannelConsentPlanner
{
    public function __construct(
        private ChannelConsentStore $store,
        private ChannelConsentSettingsProvider $settings,
        private ChannelConsentFieldProvider $fields,
        private PhoneNormalizer $normalizer,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @param array<string, ContactRecord> $records keyed by entity id
     *
     * @return array<string, ChannelConsentPlan> keyed by entity id
     */
    public function plan(array $records, string $connectionId): array
    {
        if ($records === []) {
            return [];
        }
        $all = $this->settings->forConnection($connectionId);
        $active = $this->settings->active($connectionId);
        $consents = $active === null ? [] : $this->store->forEmails(array_values(array_map(static fn (ContactRecord $record): string => $record->email, $records)));
        $fieldIds = $active === null ? [] : $this->fields->known($connectionId);

        $plans = [];
        foreach ($records as $entityId => $record) {
            $rows = $consents[$record->salesChannelId . '|' . $record->email] ?? [];
            $phone = null;
            foreach ([ConsentChannel::Sms, ConsentChannel::WhatsApp] as $channel) {
                $row = $rows[$channel->value] ?? null;
                if ($phone === null && $row !== null && $row->isGranted() && $row->phone !== null) {
                    $phone = $row->phone;
                }
            }
            if ($phone === null && $record->phone !== null) {
                $phone = $this->normalizer->normalize($record->phone, $record->countryIso ?? $all->defaultPhoneCountry);
                if ($phone === null) {
                    $this->logger->debug('ActiveCampaign phone_unnormalizable: the phone number of the record is not sent', ['entity' => $record->entity->value, 'entityId' => (string) $entityId]);
                }
            }

            $fieldValues = [];
            $lists = [];
            $tags = [];
            if ($active !== null) {
                foreach ($active->channels as $channel) {
                    $row = $rows[$channel->value] ?? null;
                    if ($row === null) {
                        continue;
                    }
                    if (isset($fieldIds[$channel->flagField()])) {
                        $fieldValues[$fieldIds[$channel->flagField()]] = $row->isGranted() ? ChannelConsentStatus::Granted->value : '';
                    }
                    if (isset($fieldIds[$channel->dateField()]) && $row->changedOn() !== null) {
                        $fieldValues[$fieldIds[$channel->dateField()]] = (string) $row->changedOn();
                    }
                    if ($row->isGranted() && $active->tags) {
                        $tags[] = $channel->tag();
                    }
                    if ($channel === ConsentChannel::Sms && $active->smsListId !== null) {
                        if (!$row->isGranted()) {
                            $lists[(string) $active->smsListId] = ListStatus::Unsubscribed;
                        } elseif ($phone !== null) {
                            $lists[(string) $active->smsListId] = ListStatus::Active;
                        }
                    }
                }
            }
            $plans[(string) $entityId] = new ChannelConsentPlan($phone, $fieldValues, $lists, $tags);
        }

        return $plans;
    }
}
