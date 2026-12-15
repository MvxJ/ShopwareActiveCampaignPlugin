<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Privacy;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStatus;
use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStore;
use Mvx\ActiveCampaign\Privacy\Data\SubjectQuery;
use Mvx\ActiveCampaign\Privacy\Erasure\EmailHasher;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;

/**
 * Coupon codes given to a person. On erasure the link to the person (e-mail hash, ActiveCampaign
 * contact id, customer) is removed and an active code becomes void; the code stays assigned, so
 * it is never given to someone else and the pool statistics stay right. The name of the customer
 * in the payload of a used Shopware code belongs to the core (order data).
 */
final readonly class CouponAssignmentData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    public function __construct(
        private Connection $connection,
        private EmailHasher $hasher,
    ) {
    }

    public static function tables(): array
    {
        return [AssignmentStore::TABLE];
    }

    public function key(): string
    {
        return 'coupons';
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        $where = $this->where($subject);
        if ($where === null) {
            return 0;
        }
        [$condition, $params] = $where;

        return (int) $this->connection->executeStatement(
            'UPDATE `' . AssignmentStore::TABLE . '`
             SET `status` = IF(`status` IN (\'reserved\', \'sent\'), \'' . AssignmentStatus::Void->value . '\', `status`),
                 `email_hash` = NULL, `remote_contact_id` = NULL, `customer_id` = NULL, `updated_at` = :erasedAt
             WHERE ' . $condition,
            $params + ['erasedAt' => AssignmentStore::date($now)],
        );
    }

    public function export(ErasureSubject $subject): array
    {
        $where = $this->where($subject);
        if ($where === null) {
            return [];
        }
        [$condition, $params] = $where;
        $rows = $this->connection->fetchAllAssociative(
            'SELECT k.`key`, k.`name`, LOWER(HEX(k.`connection_id`)) AS `connection_id`, a.`code`, a.`source`, a.`status`,
                    a.`created_at`, a.`sent_at`, a.`expires_at`, a.`redeemed_at`, a.`order_number`
             FROM `' . AssignmentStore::TABLE . '` a INNER JOIN `activecampaign_coupon_campaign` k ON k.`id` = a.`campaign_id`
             WHERE ' . str_replace(['`email_hash`', '`customer_id`'], ['a.`email_hash`', 'a.`customer_id`'], $condition) . ' ORDER BY a.`created_at`',
            $params,
        );

        return array_map(static fn (array $row): array => [
            'connectionId' => $row['connection_id'],
            'campaign' => $row['key'],
            'campaignName' => $row['name'],
            'code' => $row['code'],
            'source' => $row['source'],
            'status' => $row['status'],
            'issuedAt' => SubjectQuery::date($row['created_at']),
            'sentAt' => SubjectQuery::date($row['sent_at']),
            'expiresAt' => SubjectQuery::date($row['expires_at']),
            'redeemedAt' => SubjectQuery::date($row['redeemed_at']),
            'orderNumber' => $row['order_number'],
        ], $rows);
    }

    /**
     * @return array{0: string, 1: array<string, string>}|null
     */
    private function where(ErasureSubject $subject): ?array
    {
        $hashes = array_values(array_unique(array_map($this->hasher->hash(...), $subject->emails)));

        return SubjectQuery::where(['customer_id' => $subject->customerIds], ['email_hash' => $hashes]);
    }
}
