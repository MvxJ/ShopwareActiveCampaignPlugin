<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;

/**
 * List preferences (activecampaign_list_preference, plain SQL, dates in UTC), keyed by connection,
 * sales channel, address (lower case) and list. The customer id is optional: the customer record and
 * the newsletter recipient of one address plan the same lists, and guests work through their
 * recipient.
 */
final readonly class ListPreferenceStore
{
    public const TABLE = 'activecampaign_list_preference';

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Preferences of the records' addresses, one query.
     *
     * @param array<array-key, ContactRecord> $records keyed by entity id
     *
     * @return array<string, array<string, ListPreferenceStatus>> keyed by entity id, then list id
     */
    public function forRecords(string $connectionId, array $records): array
    {
        $emails = [];
        foreach ($records as $record) {
            if ($record->email !== '') {
                $emails[$record->email] = true;
            }
        }
        if ($emails === []) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`sales_channel_id`)) AS `channel`, `email`, `list_id`, `status` FROM `' . self::TABLE . '`
             WHERE `connection_id` = :connectionId AND `email` IN (:emails)',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'emails' => array_keys($emails)],
            ['emails' => ArrayParameterType::STRING],
        );
        $byAddress = [];
        foreach ($rows as $row) {
            $status = ListPreferenceStatus::tryFrom(self::str($row['status']));
            if ($status !== null) {
                $byAddress[self::str($row['channel']) . '|' . self::str($row['email'])][self::str($row['list_id'])] = $status;
            }
        }

        $preferences = [];
        foreach ($records as $entityId => $record) {
            $found = $byAddress[$record->salesChannelId . '|' . $record->email] ?? null;
            if ($found !== null) {
                $preferences[(string) $entityId] = $found;
            }
        }

        return $preferences;
    }

    /**
     * @return array<string, ListPreferenceStatus> keyed by list id
     */
    public function forAddress(string $connectionId, string $salesChannelId, string $email): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `list_id`, `status` FROM `' . self::TABLE . '`
             WHERE `connection_id` = :connectionId AND `sales_channel_id` = :channelId AND `email` = :email',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'channelId' => Uuid::fromHexToBytes($salesChannelId), 'email' => ContactRecordLoader::normalizeEmail($email)],
        );
        $preferences = [];
        foreach ($rows as $row) {
            $status = ListPreferenceStatus::tryFrom(self::str($row['status']));
            if ($status !== null) {
                $preferences[self::str($row['list_id'])] = $status;
            }
        }

        return $preferences;
    }

    /**
     * Inserts or updates the preferences of an address (one row per list).
     *
     * @param array<string, ListPreferenceStatus> $statuses keyed by list id
     * @param array<string, string>               $consentTexts label shown to the customer, keyed by list id
     */
    public function save(
        string $connectionId,
        string $salesChannelId,
        string $email,
        ?string $customerId,
        array $statuses,
        PreferenceSource $source,
        array $consentTexts = [],
        ?string $ipHash = null,
    ): void {
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach ($statuses as $listId => $status) {
            $this->connection->executeStatement(
                'INSERT INTO `' . self::TABLE . '` (`id`, `connection_id`, `sales_channel_id`, `email`, `customer_id`, `list_id`, `status`, `source`, `consent_text`, `ip_hash`, `created_at`)
                 VALUES (:id, :connectionId, :channelId, :email, :customerId, :listId, :status, :source, :consentText, :ipHash, :now)
                 ON DUPLICATE KEY UPDATE `status` = VALUES(`status`), `source` = VALUES(`source`), `consent_text` = VALUES(`consent_text`),
                    `ip_hash` = VALUES(`ip_hash`), `customer_id` = COALESCE(VALUES(`customer_id`), `customer_id`), `updated_at` = :now',
                [
                    'id' => Uuid::randomBytes(),
                    'connectionId' => Uuid::fromHexToBytes($connectionId),
                    'channelId' => Uuid::fromHexToBytes($salesChannelId),
                    'email' => ContactRecordLoader::normalizeEmail($email),
                    'customerId' => $customerId === null ? null : Uuid::fromHexToBytes($customerId),
                    'listId' => (string) $listId,
                    'status' => $status->value,
                    'source' => $source->value,
                    'consentText' => isset($consentTexts[$listId]) ? mb_substr($consentTexts[$listId], 0, 1024) : null,
                    'ipHash' => $ipHash,
                    'now' => $now,
                ],
            );
        }
    }

    /**
     * Moves the preferences of a customer to the customer's new address (rows of the new address win).
     */
    public function moveCustomer(string $customerId, string $email): void
    {
        $id = Uuid::fromHexToBytes($customerId);
        $email = ContactRecordLoader::normalizeEmail($email);
        $this->connection->executeStatement(
            'DELETE old FROM `' . self::TABLE . '` old
             INNER JOIN `' . self::TABLE . '` new ON new.`connection_id` = old.`connection_id` AND new.`sales_channel_id` = old.`sales_channel_id`
                AND new.`list_id` = old.`list_id` AND new.`email` = :email
             WHERE old.`customer_id` = :id AND old.`email` <> :email',
            ['id' => $id, 'email' => $email],
        );
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `email` = :email WHERE `customer_id` = :id AND `email` <> :email',
            ['id' => $id, 'email' => $email],
        );
    }

    private static function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
