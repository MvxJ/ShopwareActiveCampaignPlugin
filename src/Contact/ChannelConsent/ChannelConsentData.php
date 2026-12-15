<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Data\SubjectQuery;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;

/**
 * SMS/WhatsApp consents of a person (by e-mail address or customer): deleted on erasure, listed with
 * their proof and history in the export. Rows are kept until then, also after the customer was
 * deleted, because they prove the consent.
 */
final readonly class ChannelConsentData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public static function tables(): array
    {
        return [ChannelConsentStore::TABLE];
    }

    public function key(): string
    {
        return 'channelConsents';
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        $where = SubjectQuery::where(['customer_id' => $subject->customerIds], ['email' => $subject->emails]);
        if ($where === null) {
            return 0;
        }

        return (int) $this->connection->executeStatement('DELETE FROM `' . ChannelConsentStore::TABLE . '` WHERE ' . $where[0], $where[1]);
    }

    public function export(ErasureSubject $subject): array
    {
        $where = SubjectQuery::where(['customer_id' => $subject->customerIds], ['email' => $subject->emails]);
        if ($where === null) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`sales_channel_id`)) AS `sales_channel_id`, `email`, `channel`, `status`, `phone`, `source`, `consent_text`, `text_version`,
                    `granted_at`, `withdrawn_at`, `history`, `created_at`
             FROM `' . ChannelConsentStore::TABLE . '` WHERE ' . $where[0] . ' ORDER BY `created_at`',
            $where[1],
        );

        return array_map(static function (array $row): array {
            $history = \is_string($row['history']) ? json_decode($row['history'], true) : [];

            return [
                'salesChannelId' => $row['sales_channel_id'],
                'email' => $row['email'],
                'channel' => $row['channel'],
                'status' => $row['status'],
                'phone' => $row['phone'],
                'source' => $row['source'],
                'consentText' => $row['consent_text'],
                'textVersion' => $row['text_version'],
                'grantedAt' => SubjectQuery::date($row['granted_at']),
                'withdrawnAt' => SubjectQuery::date($row['withdrawn_at']),
                'history' => \is_array($history) ? $history : [],
                'createdAt' => SubjectQuery::date($row['created_at']),
            ];
        }, $rows);
    }
}
