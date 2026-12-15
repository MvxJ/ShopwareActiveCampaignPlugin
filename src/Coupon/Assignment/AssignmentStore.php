<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Assignment;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Assignments of promotion codes to people (plain SQL). No plain e-mail address is stored: the
 * person is the keyed e-mail hash (Privacy\Erasure\EmailHasher).
 *
 * A reservation takes one free code of the promotion (no payload in Shopware, not assigned yet)
 * with SELECT ... FOR UPDATE SKIP LOCKED, so parallel reservations never wait for each other and
 * never take the same code; the unique keys (code, active person per campaign) are the last line.
 * The Shopware code itself is not changed: its payload stays empty until the checkout uses it.
 */
final readonly class AssignmentStore
{
    public const TABLE = 'activecampaign_coupon_assignment';
    public const CODE_TABLE = 'promotion_individual_code';
    private const MAX_ATTEMPTS = 5;

    /**
     * Payload of a Shopware code blocked because its assignment expired (core accepts only codes
     * without a payload).
     */
    public const EXPIRED_PAYLOAD = ['customerName' => 'ActiveCampaign coupon expired', 'mvxActiveCampaignExpired' => true];

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * The active (reserved or sent) assignment of the person in the campaign, with the state of its code.
     */
    public function findActive(string $campaignId, string $emailHash): ?CouponAssignment
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(a.`id`)) AS `id`, LOWER(HEX(a.`campaign_id`)) AS `campaign_id`, LOWER(HEX(a.`promotion_individual_code_id`)) AS `code_id`,
                    a.`code`, a.`remote_contact_id`, a.`status`, a.`expires_at`,
                    c.`id` IS NOT NULL AS `code_exists`, c.`payload` IS NOT NULL AS `code_used`, LOWER(HEX(c.`promotion_id`)) AS `code_promotion_id`
             FROM `' . self::TABLE . '` a LEFT JOIN `' . self::CODE_TABLE . '` c ON c.`id` = a.`promotion_individual_code_id`
             WHERE a.`campaign_id` = ? AND a.`active_subject` = ?',
            [Uuid::fromHexToBytes($campaignId), $emailHash],
        );

        return $row === false ? null : self::hydrate($row);
    }

    public function reserve(
        CouponCampaign $campaign,
        string $emailHash,
        ?string $remoteContactId,
        ?string $customerId,
        CouponSource $source,
        ?\DateTimeImmutable $expiresAt,
        \DateTimeImmutable $now,
    ): ReserveOutcome {
        if ($campaign->promotionId === null) {
            return ReserveOutcome::exhausted();
        }

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            $this->connection->beginTransaction();
            try {
                $code = $this->connection->fetchAssociative(
                    'SELECT c.`id`, c.`code` FROM `' . self::CODE_TABLE . '` c
                     WHERE c.`promotion_id` = :promotionId AND c.`payload` IS NULL
                       AND NOT EXISTS (SELECT 1 FROM `' . self::TABLE . '` a WHERE a.`promotion_individual_code_id` = c.`id`)
                     ORDER BY c.`id` LIMIT 1 FOR UPDATE SKIP LOCKED',
                    ['promotionId' => Uuid::fromHexToBytes($campaign->promotionId)],
                );
                if ($code === false) {
                    $this->connection->commit();

                    return ReserveOutcome::exhausted();
                }

                $id = Uuid::randomHex();
                $this->connection->insert(self::TABLE, [
                    'id' => Uuid::fromHexToBytes($id),
                    'campaign_id' => Uuid::fromHexToBytes($campaign->id),
                    'promotion_individual_code_id' => $code['id'],
                    'code' => self::str($code['code']),
                    'remote_contact_id' => $remoteContactId,
                    'email_hash' => $emailHash,
                    'customer_id' => $customerId === null ? null : Uuid::fromHexToBytes($customerId),
                    'source' => $source->value,
                    'status' => AssignmentStatus::Reserved->value,
                    'expires_at' => $expiresAt === null ? null : self::date($expiresAt),
                    'created_at' => self::date($now),
                ]);
                $this->connection->commit();

                return ReserveOutcome::reserved(new CouponAssignment(
                    $id,
                    $campaign->id,
                    Uuid::fromBytesToHex(self::str($code['id'])),
                    self::str($code['code']),
                    $remoteContactId,
                    AssignmentStatus::Reserved,
                    $expiresAt,
                    codePromotionId: $campaign->promotionId,
                ));
            } catch (UniqueConstraintViolationException) {
                $this->connection->rollBack();
                $winner = $this->findActive($campaign->id, $emailHash);
                if ($winner !== null) {
                    return ReserveOutcome::existing($winner);
                }
            } catch (DeadlockException|LockWaitTimeoutException $error) {
                $this->connection->rollBack();
                if ($attempt === self::MAX_ATTEMPTS) {
                    throw $error;
                }
            } catch (\Throwable $error) {
                $this->connection->rollBack();

                throw $error;
            }
        }

        throw new \RuntimeException('No coupon code could be reserved after ' . self::MAX_ATTEMPTS . ' attempts.');
    }

    public function markSent(string $id, string $remoteContactId, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :sent, `remote_contact_id` = :contact, `sent_at` = COALESCE(`sent_at`, :now), `updated_at` = :now
             WHERE `id` = :id AND `status` IN (:reserved, :sent)',
            ['sent' => AssignmentStatus::Sent->value, 'reserved' => AssignmentStatus::Reserved->value, 'contact' => $remoteContactId, 'now' => self::date($now), 'id' => Uuid::fromHexToBytes($id)],
        );
    }

    public function void(string $id, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = ?, `updated_at` = ? WHERE `id` = ?',
            [AssignmentStatus::Void->value, self::date($now), Uuid::fromHexToBytes($id)],
        );
    }

    /**
     * Codes of the promotion that can still be given out.
     */
    public function freeCodes(string $promotionId): int
    {
        return self::int($this->connection->fetchOne(
            'SELECT COUNT(*) FROM `' . self::CODE_TABLE . '` c
             WHERE c.`promotion_id` = ? AND c.`payload` IS NULL
               AND NOT EXISTS (SELECT 1 FROM `' . self::TABLE . '` a WHERE a.`promotion_individual_code_id` = c.`id`)',
            [Uuid::fromHexToBytes($promotionId)],
        ));
    }

    public function totalCodes(string $promotionId): int
    {
        return self::int($this->connection->fetchOne('SELECT COUNT(*) FROM `' . self::CODE_TABLE . '` WHERE `promotion_id` = ?', [Uuid::fromHexToBytes($promotionId)]));
    }

    /**
     * @return array<string, int> status => assignments of the campaign
     */
    public function countByStatus(string $campaignId): array
    {
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT `status`, COUNT(*) FROM `' . self::TABLE . '` WHERE `campaign_id` = ? GROUP BY `status`',
            [Uuid::fromHexToBytes($campaignId)],
        );
        $counts = array_fill_keys(array_map(static fn (AssignmentStatus $status): string => $status->value, AssignmentStatus::cases()), 0);
        foreach ($rows as $status => $count) {
            $counts[(string) $status] = self::int($count);
        }

        return $counts;
    }

    /**
     * Active assignments of the codes used in an order (codes compared case-insensitively), of
     * campaigns of the given promotions.
     *
     * @param array<string, string> $codes promotion id => code
     *
     * @return list<array{id: string, campaignId: string, remoteContactId: ?string, code: string}>
     */
    public function findForRedemption(array $codes): array
    {
        $found = [];
        foreach ($codes as $code => $promotionId) {
            $row = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(a.`id`)) AS `id`, LOWER(HEX(a.`campaign_id`)) AS `campaign_id`, a.`remote_contact_id`, a.`code`
                 FROM `' . self::TABLE . '` a INNER JOIN `activecampaign_coupon_campaign` k ON k.`id` = a.`campaign_id`
                 WHERE LOWER(a.`code`) = LOWER(:code) AND k.`promotion_id` = :promotionId AND a.`status` IN (:active)',
                ['code' => (string) $code, 'promotionId' => Uuid::fromHexToBytes($promotionId), 'active' => AssignmentStatus::ACTIVE],
                ['active' => ArrayParameterType::STRING],
            );
            if ($row !== false) {
                $found[] = [
                    'id' => self::str($row['id']),
                    'campaignId' => self::str($row['campaign_id']),
                    'remoteContactId' => \is_string($row['remote_contact_id']) ? $row['remote_contact_id'] : null,
                    'code' => self::str($row['code']),
                ];
            }
        }

        return $found;
    }

    /**
     * @return bool false when the assignment was not active any more (already redeemed)
     */
    public function redeem(string $id, string $orderId, ?string $orderNumber, \DateTimeImmutable $now): bool
    {
        return $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = :redeemed, `order_id` = :orderId, `order_number` = :orderNumber, `redeemed_at` = :now, `updated_at` = :now
             WHERE `id` = :id AND `status` IN (:active)',
            [
                'redeemed' => AssignmentStatus::Redeemed->value,
                'orderId' => Uuid::fromHexToBytes($orderId),
                'orderNumber' => $orderNumber,
                'now' => self::date($now),
                'id' => Uuid::fromHexToBytes($id),
                'active' => AssignmentStatus::ACTIVE,
            ],
            ['active' => ArrayParameterType::STRING],
        ) > 0;
    }

    /**
     * Ends active assignments whose own validity is over: the Shopware code gets a payload, so the
     * checkout refuses it like a used code.
     *
     * @return int expired assignments
     */
    public function expireDue(\DateTimeImmutable $now, int $limit = 500): int
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `id`, `promotion_individual_code_id` FROM `' . self::TABLE . '`
             WHERE `status` IN (:active) AND `expires_at` IS NOT NULL AND `expires_at` < :now LIMIT ' . $limit,
            ['active' => AssignmentStatus::ACTIVE, 'now' => self::date($now)],
            ['active' => ArrayParameterType::STRING],
        );
        foreach ($rows as $row) {
            if ($row['promotion_individual_code_id'] !== null) {
                $this->connection->executeStatement(
                    'UPDATE `' . self::CODE_TABLE . '` SET `payload` = ?, `updated_at` = ? WHERE `id` = ? AND `payload` IS NULL',
                    [json_encode(self::EXPIRED_PAYLOAD, \JSON_THROW_ON_ERROR), self::date($now), $row['promotion_individual_code_id']],
                );
            }
            $this->connection->executeStatement(
                'UPDATE `' . self::TABLE . '` SET `status` = ?, `updated_at` = ? WHERE `id` = ?',
                [AssignmentStatus::Expired->value, self::date($now), $row['id']],
            );
        }

        return \count($rows);
    }

    /**
     * Deletes reservations that never reached ActiveCampaign, so their codes return to the pool.
     */
    public function pruneReserved(\DateTimeImmutable $before): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM `' . self::TABLE . '` WHERE `status` = ? AND `created_at` < ?',
            [AssignmentStatus::Reserved->value, self::date($before)],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): CouponAssignment
    {
        return new CouponAssignment(
            self::str($row['id']),
            self::str($row['campaign_id']),
            \is_string($row['code_id']) && $row['code_id'] !== '' ? $row['code_id'] : null,
            self::str($row['code']),
            \is_string($row['remote_contact_id']) ? $row['remote_contact_id'] : null,
            AssignmentStatus::from(self::str($row['status'])),
            \is_string($row['expires_at']) ? new \DateTimeImmutable($row['expires_at'], new \DateTimeZone('UTC')) : null,
            (bool) $row['code_exists'],
            (bool) $row['code_used'],
            \is_string($row['code_promotion_id']) && $row['code_promotion_id'] !== '' ? $row['code_promotion_id'] : null,
        );
    }

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    private static function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
