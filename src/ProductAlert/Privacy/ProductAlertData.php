<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Privacy;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Data\SubjectQuery;
use Mvx\ActiveCampaign\Privacy\Erasure\EmailHasher;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Product alerts of a person (by e-mail hash or customer): deleted on erasure, listed in the export.
 */
final readonly class ProductAlertData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    public function __construct(
        private Connection $connection,
        private EmailHasher $hasher,
    ) {
    }

    public static function tables(): array
    {
        return [ProductAlertStore::TABLE];
    }

    public function key(): string
    {
        return 'productAlerts';
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        $where = $this->where($subject);
        if ($where === null) {
            return 0;
        }
        [$condition, $params] = $where;

        return (int) $this->connection->executeStatement('DELETE FROM `' . ProductAlertStore::TABLE . '` WHERE ' . $condition, $params);
    }

    public function export(ErasureSubject $subject): array
    {
        $where = $this->where($subject);
        if ($where === null) {
            return [];
        }
        [$condition, $params] = $where;
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(a.`connection_id`)) AS `connection_id`, LOWER(HEX(a.`sales_channel_id`)) AS `sales_channel_id`,
                    LOWER(HEX(a.`product_id`)) AS `product_id`, COALESCE(p.`product_number`, parent.`product_number`) AS `product_number`,
                    a.`type`, a.`email`, a.`status`, a.`price_at_subscription`, a.`target_price`, a.`marketing_consent`, a.`source`,
                    a.`created_at`, a.`confirmed_at`, a.`notified_at`, a.`expires_at`
             FROM `' . ProductAlertStore::TABLE . '` a
             LEFT JOIN `product` p ON p.`id` = a.`product_id` AND p.`version_id` = :live
             LEFT JOIN `product` parent ON parent.`id` = p.`parent_id` AND parent.`version_id` = p.`version_id`
             WHERE ' . str_replace(['`email_hash`', '`customer_id`'], ['a.`email_hash`', 'a.`customer_id`'], $condition) . ' ORDER BY a.`created_at`',
            $params + ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );

        return array_map(static fn (array $row): array => [
            'connectionId' => $row['connection_id'],
            'salesChannelId' => $row['sales_channel_id'],
            'productId' => $row['product_id'],
            'productNumber' => $row['product_number'],
            'type' => $row['type'],
            'email' => $row['email'],
            'status' => $row['status'],
            'priceAtSubscription' => is_numeric($row['price_at_subscription']) ? (float) $row['price_at_subscription'] : null,
            'targetPrice' => is_numeric($row['target_price']) ? (float) $row['target_price'] : null,
            'marketingConsent' => (bool) $row['marketing_consent'],
            'source' => $row['source'],
            'createdAt' => SubjectQuery::date($row['created_at']),
            'confirmedAt' => SubjectQuery::date($row['confirmed_at']),
            'notifiedAt' => SubjectQuery::date($row['notified_at']),
            'expiresAt' => SubjectQuery::date($row['expires_at']),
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
