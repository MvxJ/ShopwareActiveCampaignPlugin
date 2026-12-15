<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Campaign;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Coupon campaigns (plain SQL). Dates are UTC.
 */
final readonly class CouponCampaignStore
{
    public const TABLE = 'activecampaign_coupon_campaign';

    private const COLUMNS = 'LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`connection_id`)) AS `connection_id`, `key`, `name`,
        LOWER(HEX(`promotion_id`)) AS `promotion_id`, `field_id`, `field_perstag`, `low_watermark`, `refill_batch`, `max_codes`,
        `code_ttl_days`, `redeemed_tag`, `track_redeemed`, `active`, `status`, `status_reason`, `checked_at`';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function find(string $id): ?CouponCampaign
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative('SELECT ' . self::COLUMNS . ' FROM `' . self::TABLE . '` WHERE `id` = ?', [Uuid::fromHexToBytes($id)]);

        return $row === false ? null : self::hydrate($row);
    }

    public function findByKey(string $connectionId, string $key): ?CouponCampaign
    {
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ' FROM `' . self::TABLE . '` WHERE `connection_id` = ? AND `key` = ?',
            [Uuid::fromHexToBytes($connectionId), $key],
        );

        return $row === false ? null : self::hydrate($row);
    }

    /**
     * @param string|null $connectionId null: every connection
     *
     * @return list<CouponCampaign>
     */
    public function list(?string $connectionId = null, bool $activeOnly = false): array
    {
        $where = [];
        $params = [];
        if ($connectionId !== null) {
            $where[] = '`connection_id` = :connectionId';
            $params['connectionId'] = Uuid::fromHexToBytes($connectionId);
        }
        if ($activeOnly) {
            $where[] = '`active` = 1';
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM `' . self::TABLE . '`' . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)) . ' ORDER BY `name`, `key`',
            $params,
        );

        return array_map(self::hydrate(...), $rows);
    }

    /**
     * @return string the id of the campaign
     */
    public function save(string $connectionId, CampaignInput $input, ?string $id, \DateTimeImmutable $now): string
    {
        $values = [
            'name' => $input->name,
            'promotion_id' => $input->promotionId === null ? null : Uuid::fromHexToBytes($input->promotionId),
            'field_id' => $input->fieldId,
            'field_perstag' => $input->fieldPerstag,
            'low_watermark' => $input->lowWatermark,
            'refill_batch' => $input->refillBatch,
            'max_codes' => $input->maxCodes,
            'code_ttl_days' => $input->codeTtlDays,
            'redeemed_tag' => $input->redeemedTag,
            'track_redeemed' => (int) $input->trackRedeemed,
            'active' => (int) $input->active,
        ];
        if ($id !== null) {
            $this->connection->update(self::TABLE, $values + ['updated_at' => self::date($now)], ['id' => Uuid::fromHexToBytes($id)]);

            return $id;
        }

        $id = Uuid::randomHex();
        $this->connection->insert(self::TABLE, $values + [
            'id' => Uuid::fromHexToBytes($id),
            'connection_id' => Uuid::fromHexToBytes($connectionId),
            '`key`' => $input->key,
            'status' => CampaignStatus::Ok->value,
            'created_at' => self::date($now),
        ]);

        return $id;
    }

    public function delete(string $id): void
    {
        $this->connection->delete(self::TABLE, ['id' => Uuid::fromHexToBytes($id)]);
    }

    /**
     * @return bool true when the status changed
     */
    public function setStatus(string $id, CampaignStatus $status, ?string $reason, \DateTimeImmutable $now): bool
    {
        $changed = $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :status, `status_reason` = :reason
             WHERE `id` = :id AND (`status` <> :status OR NOT (`status_reason` <=> :reason))',
            ['status' => $status->value, 'reason' => $reason === null ? null : mb_substr($reason, 0, 255), 'id' => Uuid::fromHexToBytes($id)],
        );
        $this->connection->executeStatement('UPDATE `' . self::TABLE . '` SET `checked_at` = ? WHERE `id` = ?', [self::date($now), Uuid::fromHexToBytes($id)]);

        return $changed > 0;
    }

    /**
     * Ids of the remote fields of the connection's campaigns (blanked when a contact is anonymised).
     *
     * @return list<int>
     */
    public function fieldIds(string $connectionId): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT `field_id` FROM `' . self::TABLE . '` WHERE `connection_id` = ? AND `field_id` IS NOT NULL',
            [Uuid::fromHexToBytes($connectionId)],
        );

        return array_values(array_map(static fn (mixed $id): int => (int) $id, array_filter($ids, is_numeric(...))));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): CouponCampaign
    {
        $int = static fn (mixed $value): ?int => is_numeric($value) ? (int) $value : null;
        $string = static fn (mixed $value): ?string => \is_string($value) && $value !== '' ? $value : null;

        return new CouponCampaign(
            self::str($row['id']),
            self::str($row['connection_id']),
            self::str($row['key']),
            self::str($row['name']),
            $string($row['promotion_id']),
            $int($row['field_id']),
            $string($row['field_perstag']),
            $int($row['low_watermark']) ?? 50,
            $int($row['refill_batch']) ?? 200,
            $int($row['max_codes']),
            $int($row['code_ttl_days']),
            $string($row['redeemed_tag']),
            (bool) $row['track_redeemed'],
            (bool) $row['active'],
            CampaignStatus::tryFrom(self::str($row['status'])) ?? CampaignStatus::Ok,
            $string($row['status_reason']),
            \is_string($row['checked_at']) ? new \DateTimeImmutable($row['checked_at'], new \DateTimeZone('UTC')) : null,
        );
    }

    private static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    private static function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
