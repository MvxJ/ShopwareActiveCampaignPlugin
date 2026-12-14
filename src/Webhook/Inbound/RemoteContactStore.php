<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbound;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Writes activecampaign_remote_contact (plain SQL): one row per connection and ActiveCampaign
 * contact with the list statuses ({list id: {status, at, source}}), the tag names and the last
 * bounce reported by webhooks. Every change runs under a row lock, so concurrent workers do not lose
 * updates. Dates are UTC.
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
                    'email' => $contact->email,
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

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    /**
     * @return array<string, array{status: string, at: ?string, source: ?string}>
     */
    private static function statuses(mixed $json): array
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
