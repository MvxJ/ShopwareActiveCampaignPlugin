<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The erasure (suppression) list: one keyed e-mail hash per connection and erased person. The list of a
 * connection is read once and kept until the container is reset or an erasure is recorded.
 */
final class ErasureStore implements ResetInterface
{
    public const TABLE = 'activecampaign_erasure';

    /** @var array<string, array<string, \DateTimeImmutable>> erased_at per hash, per connection */
    private array $cache = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly EmailHasher $hasher,
    ) {
    }

    /**
     * @param list<string> $connectionIds
     */
    public function record(array $connectionIds, string $email, ContactDeleteMode $mode, ErasureSource $source, \DateTimeImmutable $now): void
    {
        $hash = $this->hasher->hash($email);
        foreach (array_values(array_unique($connectionIds)) as $connectionId) {
            $this->connection->executeStatement(
                'INSERT INTO `' . self::TABLE . '` (`id`, `connection_id`, `email_hash`, `mode`, `source`, `erased_at`) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE `mode` = VALUES(`mode`), `source` = VALUES(`source`), `erased_at` = VALUES(`erased_at`)',
                [Uuid::randomBytes(), Uuid::fromHexToBytes($connectionId), $hash, $mode->value, $source->value, self::date($now)],
            );
        }
        $this->reset();
    }

    /**
     * Time of the erasure of the address in the connection, or null.
     */
    public function erasedAt(string $connectionId, string $email): ?\DateTimeImmutable
    {
        if (!isset($this->cache[$connectionId])) {
            $this->cache[$connectionId] = [];
            foreach ($this->connection->fetchAllAssociative(
                'SELECT `email_hash`, `erased_at` FROM `' . self::TABLE . '` WHERE `connection_id` = ?',
                [Uuid::fromHexToBytes($connectionId)],
            ) as $row) {
                if (\is_string($row['email_hash']) && \is_string($row['erased_at'])) {
                    $this->cache[$connectionId][$row['email_hash']] = self::parse($row['erased_at']);
                }
            }
        }

        return $this->cache[$connectionId][$this->hasher->hash($email)] ?? null;
    }

    /**
     * Erasures of the address in all connections (export, administration).
     *
     * @return list<array{connectionId: string, mode: string, source: string, erasedAt: string}>
     */
    public function findByEmail(string $email): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`connection_id`)) AS `connection_id`, `mode`, `source`, `erased_at` FROM `' . self::TABLE . '` WHERE `email_hash` = ? ORDER BY `erased_at`',
            [$this->hasher->hash($email)],
        );

        $result = [];
        foreach ($rows as $row) {
            if (\is_string($row['connection_id']) && \is_string($row['mode']) && \is_string($row['source']) && \is_string($row['erased_at'])) {
                $result[] = ['connectionId' => $row['connection_id'], 'mode' => $row['mode'], 'source' => $row['source'], 'erasedAt' => self::parse($row['erased_at'])->format(\DATE_ATOM)];
            }
        }

        return $result;
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    public static function parse(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
    }
}
