<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbound;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Writes activecampaign_remote_contact (plain SQL): one row per connection and ActiveCampaign
 * contact with the list statuses ({list id: {status, at, source}}), the tag names and the last
 * bounce reported by webhooks, plus the score values and the data pulled for Rule Builder conditions
 * (merge()). Every change runs under a row lock, so concurrent workers do not lose updates. E-mail
 * addresses are stored in lower case. Dates are UTC.
 */
final readonly class RemoteContactStore
{
    public const TABLE = 'activecampaign_remote_contact';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return array<string, array{status: string, at: ?string, source: ?string}> keyed by list id
     */
    public function listStatuses(string $connectionId, string $remoteId): array
    {
        $json = $this->connection->fetchOne(
            'SELECT `list_statuses` FROM `' . self::TABLE . '` WHERE `connection_id` = :connectionId AND `remote_id` = :remoteId',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'remoteId' => $remoteId],
        );

        return self::statuses($json);
    }

    /**
     * @return list<string>|null
     */
    public function tags(string $connectionId, string $remoteId): ?array
    {
        $json = $this->connection->fetchOne(
            'SELECT `tags` FROM `' . self::TABLE . '` WHERE `connection_id` = :connectionId AND `remote_id` = :remoteId',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'remoteId' => $remoteId],
        );
        $decoded = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : null;
    }

    /**
     * Changes the row of a contact (created when missing) under a row lock.
     *
     * @param callable(array{tags: ?list<string>, listStatuses: array<string, array{status: string, at: ?string, source: ?string}>, bounceType: ?string, bouncedAt: ?string}): array{tags: ?list<string>, listStatuses: array<string, array{status: string, at: ?string, source: ?string}>, bounceType: ?string, bouncedAt: ?string} $change
     */
    public function change(string $connectionId, string $remoteId, InboundContact $contact, \DateTimeImmutable $now, callable $change): void
    {
        $this->connection->transactional(function (Connection $connection) use ($connectionId, $remoteId, $contact, $now, $change): void {
            $connection->executeStatement(
                'INSERT IGNORE INTO `' . self::TABLE . '` (`id`, `connection_id`, `remote_id`, `created_at`) VALUES (:id, :connectionId, :remoteId, :now)',
                ['id' => Uuid::randomBytes(), 'connectionId' => Uuid::fromHexToBytes($connectionId), 'remoteId' => $remoteId, 'now' => self::date($now)],
            );
            $row = $connection->fetchAssociative(
                'SELECT `tags`, `list_statuses`, `bounce_type`, `bounced_at` FROM `' . self::TABLE . '`
                 WHERE `connection_id` = :connectionId AND `remote_id` = :remoteId FOR UPDATE',
                ['connectionId' => Uuid::fromHexToBytes($connectionId), 'remoteId' => $remoteId],
            );
            if ($row === false) {
                return;
            }
            $tags = \is_string($row['tags']) ? json_decode($row['tags'], true) : null;
            $state = $change([
                'tags' => \is_array($tags) ? array_values(array_filter($tags, 'is_string')) : null,
                'listStatuses' => self::statuses($row['list_statuses']),
                'bounceType' => \is_string($row['bounce_type']) ? $row['bounce_type'] : null,
                'bouncedAt' => \is_string($row['bounced_at']) ? $row['bounced_at'] : null,
            ]);

            $connection->executeStatement(
                'UPDATE `' . self::TABLE . '` SET `email` = COALESCE(:email, `email`), `customer_id` = COALESCE(:customerId, `customer_id`),
                    `newsletter_recipient_id` = COALESCE(:recipientId, `newsletter_recipient_id`), `tags` = :tags,
                    `list_statuses` = :listStatuses, `bounce_type` = :bounceType, `bounced_at` = :bouncedAt,
                    `last_event_at` = :now, `updated_at` = :now
                 WHERE `connection_id` = :connectionId AND `remote_id` = :remoteId',
                [
                    'email' => mb_strtolower($contact->email),
                    'customerId' => $contact->customerIds === [] ? null : Uuid::fromHexToBytes($contact->customerIds[0]),
                    'recipientId' => $contact->recipientIds() === [] ? null : Uuid::fromHexToBytes($contact->recipientIds()[0]),
                    'tags' => $state['tags'] === null ? null : json_encode(array_values($state['tags']), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                    'listStatuses' => $state['listStatuses'] === [] ? null : json_encode($state['listStatuses'], \JSON_THROW_ON_ERROR),
                    'bounceType' => $state['bounceType'],
                    'bouncedAt' => $state['bouncedAt'],
                    'now' => self::date($now),
                    'connectionId' => Uuid::fromHexToBytes($connectionId),
                    'remoteId' => $remoteId,
                ],
            );
        });
    }

    /**
     * Pulled data (Rule Builder): changes the rows of several contacts (created when missing) under
     * row locks, one transaction per chunk. Unlike change() it does not touch last_event_at (the
     * time of the last webhook) but stamps refreshed_at.
     *
     * @param array<array-key, array{email: ?string, customerId: ?string}> $contacts keyed by remote id (numeric keys are ints)
     * @param callable(string, array{tags: ?list<string>, listStatuses: array<string, array{status: string, at: ?string, source: ?string}>, scores: array<string, float>, lastEventAt: ?string}): array{tags: ?list<string>, listStatuses: array<string, array{status: string, at: ?string, source: ?string}>, scores: array<string, float>, lastEventAt: ?string} $change
     */
    public function merge(string $connectionId, array $contacts, \DateTimeImmutable $now, callable $change): void
    {
        $connectionKey = Uuid::fromHexToBytes($connectionId);
        foreach (array_chunk($contacts, 200, true) as $chunk) {
            $this->connection->transactional(function (Connection $connection) use ($connectionKey, $chunk, $now, $change): void {
                foreach ($chunk as $remoteId => $contact) {
                    $connection->executeStatement(
                        'INSERT IGNORE INTO `' . self::TABLE . '` (`id`, `connection_id`, `remote_id`, `created_at`) VALUES (:id, :connectionId, :remoteId, :now)',
                        ['id' => Uuid::randomBytes(), 'connectionId' => $connectionKey, 'remoteId' => (string) $remoteId, 'now' => self::date($now)],
                    );
                }
                $rows = $connection->fetchAllAssociative(
                    'SELECT `remote_id`, `tags`, `list_statuses`, `scores`, `last_event_at` FROM `' . self::TABLE . '`
                     WHERE `connection_id` = :connectionId AND `remote_id` IN (:remoteIds) FOR UPDATE',
                    ['connectionId' => $connectionKey, 'remoteIds' => array_map('strval', array_keys($chunk))],
                    ['remoteIds' => ArrayParameterType::STRING],
                );
                foreach ($rows as $row) {
                    $remoteId = \is_scalar($row['remote_id']) ? (string) $row['remote_id'] : '';
                    $contact = $chunk[$remoteId] ?? null;
                    if ($contact === null) {
                        continue;
                    }
                    $tags = \is_string($row['tags']) ? json_decode($row['tags'], true) : null;
                    $state = $change($remoteId, [
                        'tags' => \is_array($tags) ? array_values(array_filter($tags, 'is_string')) : null,
                        'listStatuses' => self::statuses($row['list_statuses']),
                        'scores' => self::scores($row['scores']),
                        'lastEventAt' => \is_string($row['last_event_at']) ? $row['last_event_at'] : null,
                    ]);
                    $connection->executeStatement(
                        'UPDATE `' . self::TABLE . '` SET `email` = COALESCE(:email, `email`), `customer_id` = COALESCE(`customer_id`, :customerId),
                            `tags` = :tags, `list_statuses` = :listStatuses, `scores` = :scores, `refreshed_at` = :now, `updated_at` = :now
                         WHERE `connection_id` = :connectionId AND `remote_id` = :remoteId',
                        [
                            'email' => $contact['email'] === null ? null : mb_strtolower($contact['email']),
                            'customerId' => $contact['customerId'] === null ? null : Uuid::fromHexToBytes($contact['customerId']),
                            'tags' => $state['tags'] === null ? null : json_encode(array_values($state['tags']), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                            'listStatuses' => $state['listStatuses'] === [] ? null : json_encode($state['listStatuses'], \JSON_THROW_ON_ERROR),
                            'scores' => $state['scores'] === [] ? null : json_encode($state['scores'], \JSON_THROW_ON_ERROR),
                            'now' => self::date($now),
                            'connectionId' => $connectionKey,
                            'remoteId' => $remoteId,
                        ],
                    );
                }
            });
        }
    }

    /**
     * @return array<array-key, array{email: ?string, customerId: ?string}> rows with tags, keyed by remote id
     */
    public function contactsWithTags(string $connectionId): array
    {
        $contacts = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `remote_id`, `email`, LOWER(HEX(`customer_id`)) AS `customer_id` FROM `' . self::TABLE . '`
             WHERE `connection_id` = ? AND `tags` IS NOT NULL AND JSON_LENGTH(`tags`) > 0',
            [Uuid::fromHexToBytes($connectionId)],
        ) as $row) {
            $contacts[\is_scalar($row['remote_id']) ? (string) $row['remote_id'] : ''] = [
                'email' => \is_string($row['email']) ? $row['email'] : null,
                'customerId' => \is_string($row['customer_id']) && $row['customer_id'] !== '' ? $row['customer_id'] : null,
            ];
        }

        return $contacts;
    }

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    /**
     * @return array<string, float> keyed by score id
     */
    public static function scores(mixed $json): array
    {
        $decoded = \is_string($json) ? json_decode($json, true) : null;
        $scores = [];
        foreach (\is_array($decoded) ? $decoded : [] as $scoreId => $value) {
            if (is_numeric($value)) {
                $scores[(string) $scoreId] = (float) $value;
            }
        }

        return $scores;
    }

    /**
     * @return array<string, array{status: string, at: ?string, source: ?string}>
     */
    public static function statuses(mixed $json): array
    {
        $decoded = \is_string($json) ? json_decode($json, true) : null;
        $statuses = [];
        foreach (\is_array($decoded) ? $decoded : [] as $listId => $entry) {
            if (\is_array($entry) && \is_string($entry['status'] ?? null)) {
                $statuses[(string) $listId] = [
                    'status' => $entry['status'],
                    'at' => \is_string($entry['at'] ?? null) ? $entry['at'] : null,
                    'source' => \is_string($entry['source'] ?? null) ? $entry['source'] : null,
                ];
            }
        }

        return $statuses;
    }
}
