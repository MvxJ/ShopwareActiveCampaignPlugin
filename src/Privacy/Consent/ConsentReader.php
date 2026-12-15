<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Consent;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Data\SubjectQuery;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;

/**
 * Consents of a person from their sources of truth (see ConsentType).
 */
final readonly class ConsentReader
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $remoteContacts local copies of the ActiveCampaign contacts
     * @param list<array<string, mixed>> $formSubmissions
     *
     * @return array<string, mixed> keyed by ConsentType
     */
    public function read(ErasureSubject $subject, array $remoteContacts = [], array $formSubmissions = []): array
    {
        $newsletter = $subject->emails === [] ? [] : array_map(static fn (array $row): array => [
            'salesChannelId' => $row['sales_channel_id'],
            'status' => $row['status'],
            'confirmedAt' => SubjectQuery::date($row['confirmed_at']),
            'createdAt' => SubjectQuery::date($row['created_at']),
            'source' => 'shopware.newsletter_recipient',
        ], $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`sales_channel_id`)) AS `sales_channel_id`, `status`, `confirmed_at`, `created_at` FROM `newsletter_recipient` WHERE `email` IN (:emails)',
            ['emails' => $subject->emails],
            ['emails' => ArrayParameterType::STRING],
        ));

        $lists = [];
        foreach ($remoteContacts as $contact) {
            if (\is_array($contact['listStatuses'] ?? null)) {
                $lists[] = ['connectionId' => $contact['connectionId'] ?? null, 'lists' => $contact['listStatuses'], 'source' => 'activecampaign.list_statuses'];
            }
        }

        return [
            ConsentType::Newsletter->value => ['shopware' => $newsletter, 'activeCampaignLists' => $lists],
            ConsentType::Tracking->value => ['stored' => false, 'source' => 'cookie mvx-active-campaign-tracking or Store API context, decided in the browser'],
            ConsentType::FormsEmbed->value => ['stored' => false, 'source' => 'cookie mvx-active-campaign-forms, decided in the browser'],
            ConsentType::Form->value => self::formConsents($formSubmissions),
            ConsentType::ListPreference->value => ['source' => 'activecampaign_list_preference, see local.listPreferences'],
            ConsentType::ProductAlert->value => ['source' => 'activecampaign_product_alert, see local.productAlerts'],
            ConsentType::Sms->value => ['source' => 'activecampaign_channel_consent (channel sms), see local.channelConsents'],
            ConsentType::WhatsApp->value => ['source' => 'activecampaign_channel_consent (channel whatsapp), see local.channelConsents'],
            ConsentType::OtherLegalBasis->value => ['source' => 'merchant configuration (list mappings without consent, flow and cart options), see the event log'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $formSubmissions
     *
     * @return list<array<string, mixed>>
     */
    private static function formConsents(array $formSubmissions): array
    {
        $consents = [];
        foreach ($formSubmissions as $submission) {
            if (($submission['consentGiven'] ?? null) !== true) {
                continue;
            }
            $consents[] = [
                'connectionId' => $submission['connectionId'] ?? null,
                'formElementId' => $submission['formElementId'] ?? null,
                'consentText' => $submission['consentText'] ?? null,
                'at' => $submission['createdAt'] ?? null,
                'confirmedAt' => $submission['confirmedAt'] ?? null,
            ];
        }

        return $consents;
    }
}
