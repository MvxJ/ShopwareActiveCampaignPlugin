<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Log;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Plain SQL access to activecampaign_log: insert (log handler), pruning and the counts of the
 * dashboard. All dates are UTC.
 */
final readonly class LogStore
{
    public const TABLE = 'activecampaign_log';
    public const DEFAULT_RETENTION_DAYS = 30;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param array<string, mixed> $context already redacted
     */
    public function insert(
        string $level,
        LogCategory $category,
        ?string $code,
        string $message,
        array $context,
        ?string $connectionId,
        ?string $entityName,
        ?string $entityId,
        \DateTimeImmutable $at,
    ): void {
        $this->connection->insert(self::TABLE, [
            'id' => Uuid::randomBytes(),
            'connection_id' => $connectionId === null ? null : Uuid::fromHexToBytes($connectionId),
            'level' => mb_substr($level, 0, 16),
            'category' => $category->value,
            'code' => $code === null ? null : mb_substr($code, 0, 64),
            'message' => mb_substr($message, 0, 1024),
            'context' => $context === [] ? null : json_encode($context, \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE),
            'entity_name' => $entityName,
            'entity_id' => $entityId === null ? null : Uuid::fromHexToBytes($entityId),
            'created_at' => self::date($at),
        ]);
    }

    /**
     * @return int number of rows deleted
     */
    public function prune(\DateTimeImmutable $before): int
    {
        $deleted = 0;
        do {
            $rows = (int) $this->connection->executeStatement(
                'DELETE FROM `' . self::TABLE . '` WHERE `created_at` < :before LIMIT 5000',
                ['before' => self::date($before)],
            );
            $deleted += $rows;
        } while ($rows === 5000);

        return $deleted;
    }

    /**
     * Rate limit answers (HTTP 429) of an ActiveCampaign account since $since.
     */
    public function countRateLimited(string $accountKey, \DateTimeImmutable $since): int
    {
        return self::toInt($this->connection->fetchOne(
            'SELECT COUNT(*) FROM `' . self::TABLE . '`
             WHERE `created_at` >= :since AND `code` = :code AND JSON_UNQUOTE(JSON_EXTRACT(`context`, \'$.account\')) = :account',
            ['since' => self::date($since), 'code' => 'http_429', 'account' => $accountKey],
        ));
    }

    private static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
