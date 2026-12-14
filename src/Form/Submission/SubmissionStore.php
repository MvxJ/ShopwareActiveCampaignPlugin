<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Submission;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Form submissions (plain SQL, dates in UTC). A row is the proof of the consent: after the retention
 * period the personal values (e-mail, field values, confirmation hash) are blanked, while the
 * timestamps, the e-mail hash, the IP hash, the consent text, the element and the connection stay
 * until the contact is deleted in the shop.
 */
final readonly class SubmissionStore
{
    public const TABLE = 'activecampaign_form_submission';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public static function emailHash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    public function insert(NewSubmission $submission, \DateTimeImmutable $now): string
    {
        $id = Uuid::randomHex();
        $this->connection->insert(self::TABLE, [
            'id' => Uuid::fromHexToBytes($id),
            'connection_id' => Uuid::fromHexToBytes($submission->connectionId),
            'sales_channel_id' => Uuid::fromHexToBytes($submission->salesChannelId),
            'cms_slot_id' => $submission->cmsSlotId === null ? null : Uuid::fromHexToBytes($submission->cmsSlotId),
            'language_id' => $submission->languageId === null ? null : Uuid::fromHexToBytes($submission->languageId),
            'source' => $submission->source->value,
            'email' => $submission->email,
            'email_hash' => self::emailHash($submission->email),
            'payload' => json_encode($submission->payload, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE),
            'consent_given' => $submission->consentGiven ? 1 : 0,
            'consent_text' => $submission->consentText,
            'status' => $submission->status->value,
            'confirm_hash' => $submission->confirmHash,
            'ip_hash' => $submission->ipHash,
            'attempts' => 0,
            'created_at' => self::date($now),
            'confirmed_at' => $submission->status === SubmissionStatus::Queued && $submission->consentGiven ? self::date($now) : null,
        ]);

        return $id;
    }

    public function find(string $id): ?SubmissionRecord
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`connection_id`)) AS `connection_id`, LOWER(HEX(`sales_channel_id`)) AS `sales_channel_id`,
                    `status`, `email`, `payload`, `confirm_hash`, `created_at`
             FROM `' . self::TABLE . '` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($id)],
        );
        if ($row === false) {
            return null;
        }
        $payload = \is_string($row['payload']) ? json_decode($row['payload'], true) : null;

        return new SubmissionRecord(
            self::str($row['id']),
            self::str($row['connection_id']),
            self::str($row['sales_channel_id']),
            SubmissionStatus::tryFrom(self::str($row['status'])) ?? SubmissionStatus::Failed,
            \is_string($row['email']) ? $row['email'] : null,
            self::payload($payload),
            \is_string($row['confirm_hash']) ? $row['confirm_hash'] : null,
            new \DateTimeImmutable(self::str($row['created_at']), new \DateTimeZone('UTC')),
        );
    }

    /**
     * Pending to queued; false when the row was not pending (already confirmed or expired).
     */
    public function confirm(string $id, \DateTimeImmutable $now): bool
    {
        return $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :queued, `confirmed_at` = :now, `updated_at` = :now
             WHERE `id` = :id AND `status` = :pending',
            ['queued' => SubmissionStatus::Queued->value, 'pending' => SubmissionStatus::PendingConfirmation->value, 'now' => self::date($now), 'id' => Uuid::fromHexToBytes($id)],
        ) > 0;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function savePayload(string $id, array $payload, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `payload` = :payload, `updated_at` = :now WHERE `id` = :id',
            ['payload' => json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE), 'now' => self::date($now), 'id' => Uuid::fromHexToBytes($id)],
        );
    }

    public function finish(string $id, SubmissionStatus $status, ?string $error, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :status, `error` = :error, `next_attempt_at` = NULL, `updated_at` = :now,
                    `sent_at` = IF(:status = :sent, :now, `sent_at`), `attempts` = `attempts` + 1
             WHERE `id` = :id AND `status` = :queued',
            [
                'status' => $status->value,
                'sent' => SubmissionStatus::Sent->value,
                'queued' => SubmissionStatus::Queued->value,
                'error' => $error === null ? null : mb_substr($error, 0, 255),
                'now' => self::date($now),
                'id' => Uuid::fromHexToBytes($id),
            ],
        );
    }

    public function scheduleRetry(string $id, \DateTimeImmutable $nextAttemptAt, string $error, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `next_attempt_at` = :next, `error` = :error, `attempts` = `attempts` + 1, `updated_at` = :now WHERE `id` = :id',
            ['next' => self::date($nextAttemptAt), 'error' => mb_substr($error, 0, 255), 'now' => self::date($now), 'id' => Uuid::fromHexToBytes($id)],
        );
    }

    /**
     * Queued rows whose message was lost: no retry is scheduled after $before.
     *
     * @return list<array{id: string, connectionId: string}>
     */
    public function findLostQueued(\DateTimeImmutable $before, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`connection_id`)) AS `connection_id` FROM `' . self::TABLE . '`
             WHERE `status` = :queued AND COALESCE(`next_attempt_at`, `updated_at`, `created_at`) < :before
             ORDER BY `created_at` LIMIT ' . max(1, $limit),
            ['queued' => SubmissionStatus::Queued->value, 'before' => self::date($before)],
        );

        return array_map(static fn (array $row): array => ['id' => self::str($row['id']), 'connectionId' => self::str($row['connection_id'])], $rows);
    }

    /**
     * Unconfirmed submissions older than the confirmation window expire.
     */
    public function expirePending(\DateTimeImmutable $before, \DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :expired, `updated_at` = :now WHERE `status` = :pending AND `created_at` < :before',
            ['expired' => SubmissionStatus::Expired->value, 'pending' => SubmissionStatus::PendingConfirmation->value, 'before' => self::date($before), 'now' => self::date($now)],
        );
    }

    /**
     * Blanks the personal values of finished submissions older than $before. The consent proof stays.
     */
    public function blank(\DateTimeImmutable $before, \DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '`
             SET `email` = NULL, `payload` = NULL, `confirm_hash` = NULL, `error` = NULL, `blanked_at` = :now, `updated_at` = :now
             WHERE `status` IN (:finished) AND `blanked_at` IS NULL AND `created_at` < :before',
            [
                'finished' => [SubmissionStatus::Sent->value, SubmissionStatus::Failed->value, SubmissionStatus::Expired->value],
                'before' => self::date($before),
                'now' => self::date($now),
            ],
            ['finished' => ArrayParameterType::STRING],
        );
    }

    /**
     * Erasure of the addresses: every submission is reduced to its consent proof (time, consent text,
     * form element, connection, keyed e-mail hash); the address, the values, the IP hash and the
     * tokens are removed and unfinished submissions expire.
     *
     * @param array<string, string> $keyedHashes plain e-mail hash (emailHash()) => keyed hash
     */
    public function reduceByEmailHashes(array $keyedHashes, \DateTimeImmutable $now): int
    {
        $reduced = 0;
        foreach ($keyedHashes as $plain => $keyed) {
            $reduced += (int) $this->connection->executeStatement(
                'UPDATE `' . self::TABLE . '`
                 SET `email` = NULL, `payload` = NULL, `confirm_hash` = NULL, `ip_hash` = NULL, `error` = NULL, `next_attempt_at` = NULL,
                     `email_hash` = :keyed, `status` = IF(`status` IN (:open), :expired, `status`),
                     `blanked_at` = COALESCE(`blanked_at`, :now), `updated_at` = :now
                 WHERE `email_hash` = :plain',
                [
                    'keyed' => $keyed,
                    'plain' => (string) $plain,
                    'open' => [SubmissionStatus::PendingConfirmation->value, SubmissionStatus::Queued->value],
                    'expired' => SubmissionStatus::Expired->value,
                    'now' => self::date($now),
                ],
                ['open' => ArrayParameterType::STRING],
            );
        }

        return $reduced;
    }

    /**
     * Lists the address subscribed to through confirmed form submissions in the sales channel.
     *
     * @return list<int>
     */
    public function subscribedLists(string $email, string $salesChannelId): array
    {
        $rows = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(`payload`, \'$.listId\')) FROM `' . self::TABLE . '`
             WHERE `email_hash` = :hash AND `sales_channel_id` = :channel AND `status` IN (:confirmed) AND `payload` IS NOT NULL',
            [
                'hash' => self::emailHash($email),
                'channel' => Uuid::fromHexToBytes($salesChannelId),
                'confirmed' => [SubmissionStatus::Queued->value, SubmissionStatus::Sent->value],
            ],
            ['confirmed' => ArrayParameterType::STRING],
        );

        return array_values(array_unique(array_map(intval(...), array_filter($rows, static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0))));
    }

    /**
     * @return array<string, int> number of submissions per status created since $since
     */
    public function countByStatus(string $connectionId, \DateTimeImmutable $since): array
    {
        $counts = array_fill_keys(array_map(static fn (SubmissionStatus $status): string => $status->value, SubmissionStatus::cases()), 0);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `status`, COUNT(*) AS `count` FROM `' . self::TABLE . '`
             WHERE `connection_id` = :connectionId AND `created_at` >= :since GROUP BY `status`',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'since' => self::date($since)],
        );
        foreach ($rows as $row) {
            $counts[self::str($row['status'])] = is_numeric($row['count']) ? (int) $row['count'] : 0;
        }

        return $counts;
    }

    private static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    /**
     * @return array<string, mixed>
     */
    private static function payload(mixed $payload): array
    {
        $result = [];
        foreach (\is_array($payload) ? $payload : [] as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    private static function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
