<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Privacy;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Retention\RetentionPrunerInterface;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertStatus;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Mvx\ActiveCampaign\ProductAlert\Detection\AlertStateStore;

/**
 * Daily: active alerts past their lifetime expire; unconfirmed alerts are deleted after the seven
 * days of the confirmation link; used, expired and cancelled alerts after 30 days; states of
 * products nobody waits for any more (no open alert, not on a wishlist) after a day.
 */
final readonly class ProductAlertPruner implements RetentionPrunerInterface
{
    public const PENDING_DAYS = 7;
    public const CLOSED_DAYS = 30;

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function name(): string
    {
        return 'product_alerts';
    }

    public function prune(\DateTimeImmutable $now): int
    {
        $date = static fn (string $modifier): string => ProductAlertStore::date($now->modify($modifier));
        $table = ProductAlertStore::TABLE;

        $affected = (int) $this->connection->executeStatement(
            'UPDATE `' . $table . '` SET `status` = ?, `updated_at` = ? WHERE `status` = ? AND `expires_at` < ?',
            [AlertStatus::Expired->value, ProductAlertStore::date($now), AlertStatus::Active->value, ProductAlertStore::date($now)],
        );
        $affected += (int) $this->connection->executeStatement(
            'DELETE FROM `' . $table . '` WHERE `status` = ? AND `created_at` < ?',
            [AlertStatus::Pending->value, $date('-' . self::PENDING_DAYS . ' days')],
        );
        $affected += (int) $this->connection->executeStatement(
            'DELETE FROM `' . $table . '` WHERE `status` IN (?, ?, ?) AND COALESCE(`updated_at`, `created_at`) < ?',
            [AlertStatus::Notified->value, AlertStatus::Expired->value, AlertStatus::Cancelled->value, $date('-' . self::CLOSED_DAYS . ' days')],
        );
        $affected += (int) $this->connection->executeStatement(
            'DELETE s FROM `' . AlertStateStore::TABLE . '` s
             WHERE s.`updated_at` < ?
                AND NOT EXISTS (SELECT 1 FROM `' . $table . '` a WHERE a.`product_id` = s.`product_id` AND a.`sales_channel_id` = s.`sales_channel_id` AND a.`status` IN (?, ?))
                AND NOT EXISTS (SELECT 1 FROM `customer_wishlist_product` wp INNER JOIN `customer_wishlist` w ON w.`id` = wp.`customer_wishlist_id`
                    WHERE wp.`product_id` = s.`product_id` AND w.`sales_channel_id` = s.`sales_channel_id`)',
            [$date('-1 day'), AlertStatus::Pending->value, AlertStatus::Active->value],
        );

        return $affected;
    }
}
