<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * SMS and WhatsApp consents (activecampaign_channel_consent, plain SQL, dates in UTC), one row per
 * sales channel, address (lower case) and channel. A change keeps the previous grant or withdrawal
 * in `history` (the last HISTORY_LIMIT entries), so the proof of an earlier consent survives a
 * re-grant.
 */
final readonly class ChannelConsentStore
{
    public const TABLE = 'activecampaign_channel_consent';
    public const HISTORY_LIMIT = 20;

    private const COLUMNS = 'LOWER(HEX(`sales_channel_id`)) AS `sales_channel_id`, `email`, LOWER(HEX(`customer_id`)) AS `customer_id`, `channel`, `status`,
        `phone`, `source`, `consent_text`, `text_version`, `granted_at`, `withdrawn_at`';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Consents of several addresses, one query.
     *
     * @param list<string> $emails
     *
     * @return array<string, array<string, ChannelConsent>> keyed by "salesChannelId|email", then channel
     */
    public function forEmails(array $emails): array
    {
        $emails = array_values(array_unique(array_filter(array_map(ContactRecordLoader::normalizeEmail(...), $emails), static fn (string $email): bool => $email !== '')));
        if ($emails === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM `' . self::TABLE . '` WHERE `email` IN (:emails)',
            ['emails' => $emails],
            ['emails' => ArrayParameterType::STRING],
        );
        $consents = [];
        foreach ($rows as $row) {
            $consent = self::consent($row);
            if ($consent !== null) {
                $consents[$consent->salesChannelId . '|' . $consent->email][$consent->channel->value] = $consent;
            }
        }

        return $consents;
    }

    /**
     * @return array<string, ChannelConsent> keyed by channel
     */
    public function forAddress(string $salesChannelId, string $email): array
    {
        return $this->forEmails([$email])[$salesChannelId . '|' . ContactRecordLoader::normalizeEmail($email)] ?? [];
    }

    /**
     * Stores a grant or withdrawal; the previous state goes into the history.
     */
    public function change(
        string $salesChannelId,
        string $email,
        ?string $customerId,
        ConsentChannel $channel,
        ChannelConsentStatus $status,
        ?string $phone,
        string $source,
        ?string $consentText,
        ?string $ipHash,
        \DateTimeImmutable $now,
    ): void {
        $email = ContactRecordLoader::normalizeEmail($email);
        $at = $now->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $text = $consentText === null ? null : mb_substr($consentText, 0, 1024);
        $granted = $status === ChannelConsentStatus::Granted;

        $this->connection->transactional(function (Connection $connection) use ($salesChannelId, $email, $customerId, $channel, $status, $phone, $source, $text, $ipHash, $at, $granted): void {
            $row = $connection->fetchAssociative(
                'SELECT `id`, `status`, `phone`, `source`, `consent_text`, `text_version`, `granted_at`, `withdrawn_at`, `history` FROM `' . self::TABLE . '`
                 WHERE `sales_channel_id` = :channel AND `email` = :email AND `channel` = :type FOR UPDATE',
                ['channel' => Uuid::fromHexToBytes($salesChannelId), 'email' => $email, 'type' => $channel->value],
            );
            if ($row === false) {
                $connection->executeStatement(
                    'INSERT INTO `' . self::TABLE . '` (`id`, `sales_channel_id`, `email`, `customer_id`, `channel`, `status`, `phone`, `source`, `consent_text`, `text_version`, `ip_hash`, `granted_at`, `withdrawn_at`, `history`, `created_at`)
                     VALUES (:id, :channel, :email, :customerId, :type, :status, :phone, :source, :text, :version, :ipHash, :grantedAt, :withdrawnAt, :history, :now)',
                    [
                        'id' => Uuid::randomBytes(),
                        'channel' => Uuid::fromHexToBytes($salesChannelId),
                        'email' => $email,
                        'customerId' => $customerId === null ? null : Uuid::fromHexToBytes($customerId),
                        'type' => $channel->value,
                        'status' => $status->value,
                        'phone' => $phone,
                        'source' => $source,
                        'text' => $granted ? $text : null,
                        'version' => $granted && $text !== null ? self::textVersion($text) : null,
                        'ipHash' => $ipHash,
                        'grantedAt' => $granted ? $at : null,
                        'withdrawnAt' => $granted ? null : $at,
                        'history' => '[]',
                        'now' => $at,
                    ],
                );

                return;
            }

            $history = \is_string($row['history']) ? json_decode($row['history'], true) : [];
            $history = \is_array($history) ? array_values($history) : [];
            $history[] = [
                'status' => $row['status'],
                'phone' => $row['phone'],
                'source' => $row['source'],
                'consentText' => $row['consent_text'],
                'textVersion' => $row['text_version'],
                'grantedAt' => $row['granted_at'],
                'withdrawnAt' => $row['withdrawn_at'],
            ];
            $history = \array_slice($history, -self::HISTORY_LIMIT);

            $connection->executeStatement(
                'UPDATE `' . self::TABLE . '` SET `status` = :status, `source` = :source, `ip_hash` = :ipHash, `history` = :history, `updated_at` = :now,
                    `customer_id` = COALESCE(:customerId, `customer_id`),'
                . ($granted
                    ? ' `phone` = :phone, `consent_text` = :text, `text_version` = :version, `granted_at` = :now, `withdrawn_at` = NULL'
                    : ' `withdrawn_at` = :now')
                . ' WHERE `id` = :id',
                array_merge([
                    'id' => $row['id'],
                    'status' => $status->value,
                    'source' => $source,
                    'ipHash' => $ipHash,
                    'history' => json_encode($history, \JSON_THROW_ON_ERROR),
                    'now' => $at,
                    'customerId' => $customerId === null ? null : Uuid::fromHexToBytes($customerId),
                ], $granted ? ['phone' => $phone, 'text' => $text, 'version' => $text === null ? null : self::textVersion($text)] : []),
            );
        });
    }

    /**
     * Moves the consents of a customer to the customer's new address (rows of the new address win).
     */
    public function moveCustomer(string $customerId, string $email): void
    {
        $id = Uuid::fromHexToBytes($customerId);
        $email = ContactRecordLoader::normalizeEmail($email);
        $this->connection->executeStatement(
            'DELETE old FROM `' . self::TABLE . '` old
             INNER JOIN `' . self::TABLE . '` new ON new.`sales_channel_id` = old.`sales_channel_id` AND new.`channel` = old.`channel` AND new.`email` = :email
             WHERE old.`customer_id` = :id AND old.`email` <> :email',
            ['id' => $id, 'email' => $email],
        );
        $this->connection->executeStatement('UPDATE `' . self::TABLE . '` SET `email` = :email WHERE `customer_id` = :id AND `email` <> :email', ['id' => $id, 'email' => $email]);
    }

    public static function textVersion(string $text): string
    {
        return hash('sha256', $text);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function consent(array $row): ?ChannelConsent
    {
        $channel = ConsentChannel::tryFrom(self::str($row['channel']) ?? '');
        $status = ChannelConsentStatus::tryFrom(self::str($row['status']) ?? '');
        $salesChannelId = self::str($row['sales_channel_id']);
        if ($channel === null || $status === null || $salesChannelId === null) {
            return null;
        }

        return new ChannelConsent(
            $salesChannelId,
            self::str($row['email']) ?? '',
            self::str($row['customer_id']),
            $channel,
            $status,
            self::str($row['phone']),
            self::str($row['source']) ?? '',
            self::str($row['consent_text']),
            self::str($row['text_version']),
            self::str($row['granted_at']),
            self::str($row['withdrawn_at']),
        );
    }

    private static function str(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }
}
