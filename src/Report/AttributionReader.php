<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Revenue attributed to ActiveCampaign by campaign code, computed from the Shopware orders (no
 * ActiveCampaign call): orders of the given sales channels, not cancelled, whose campaign or
 * affiliate code starts with the prefix. A code "<prefix>-<campaign id>" links the order to an
 * ActiveCampaign campaign. Amounts are converted to the default currency.
 */
final readonly class AttributionReader
{
    public const TOP_PRODUCTS = 10;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Campaign id of an attribution code, e.g. "ac-123" or "ac_123_newsletter" with the prefix "ac".
     */
    public static function campaignId(string $code, string $prefix): ?string
    {
        $pattern = '/^' . preg_quote($prefix, '/') . '[-_]?(\d+)(?:\D.*)?$/i';

        return preg_match($pattern, trim($code), $match) === 1 ? $match[1] : null;
    }

    /**
     * @param list<string> $salesChannelIds hex ids
     *
     * @return array{currency: string, revenue: float, orders: int, days: list<array{date: string, revenue: float, orders: int}>, campaigns: array<string, array{revenue: float, orders: int}>}
     */
    public function summary(array $salesChannelIds, \DateTimeImmutable $from, \DateTimeImmutable $to, string $prefix): array
    {
        $summary = ['currency' => $this->defaultCurrency(), 'revenue' => 0.0, 'orders' => 0, 'days' => [], 'campaigns' => []];
        if ($salesChannelIds === [] || trim($prefix) === '') {
            return $summary;
        }

        [$where, $parameters] = $this->filter($salesChannelIds, $from, $to, $prefix);
        foreach ($this->connection->fetchAllAssociative(
            'SELECT o.`campaign_code`, o.`affiliate_code`, COUNT(*) AS `orders`, SUM(o.`amount_total` / o.`currency_factor`) AS `revenue`
             FROM `order` o LEFT JOIN `state_machine_state` s ON s.`id` = o.`state_id`
             WHERE ' . $where . ' GROUP BY o.`campaign_code`, o.`affiliate_code`',
            $parameters,
            ['channels' => ArrayParameterType::BINARY],
        ) as $row) {
            $orders = ReportValue::int($row['orders']);
            $revenue = ReportValue::float($row['revenue']);
            $summary['orders'] += $orders;
            $summary['revenue'] += $revenue;
            $campaignId = self::campaignId(ReportValue::text($row['campaign_code']), $prefix) ?? self::campaignId(ReportValue::text($row['affiliate_code']), $prefix);
            if ($campaignId !== null) {
                $summary['campaigns'][$campaignId] ??= ['revenue' => 0.0, 'orders' => 0];
                $summary['campaigns'][$campaignId]['revenue'] += $revenue;
                $summary['campaigns'][$campaignId]['orders'] += $orders;
            }
        }

        foreach ($this->connection->fetchAllAssociative(
            'SELECT DATE(o.`order_date_time`) AS `day`, COUNT(*) AS `orders`, SUM(o.`amount_total` / o.`currency_factor`) AS `revenue`
             FROM `order` o LEFT JOIN `state_machine_state` s ON s.`id` = o.`state_id`
             WHERE ' . $where . ' GROUP BY `day` ORDER BY `day`',
            $parameters,
            ['channels' => ArrayParameterType::BINARY],
        ) as $row) {
            $summary['days'][] = ['date' => ReportValue::text($row['day']), 'revenue' => round(ReportValue::float($row['revenue']), 2), 'orders' => ReportValue::int($row['orders'])];
        }

        $summary['revenue'] = round($summary['revenue'], 2);
        foreach ($summary['campaigns'] as $id => $campaign) {
            $summary['campaigns'][$id]['revenue'] = round($campaign['revenue'], 2);
        }

        return $summary;
    }

    /**
     * Best selling products of the attributed orders by revenue (default currency).
     *
     * @param list<string> $salesChannelIds hex ids
     *
     * @return list<array{productId: ?string, label: string, quantity: int, revenue: float}>
     */
    public function topProducts(array $salesChannelIds, \DateTimeImmutable $from, \DateTimeImmutable $to, string $prefix): array
    {
        if ($salesChannelIds === [] || trim($prefix) === '') {
            return [];
        }

        [$where, $parameters] = $this->filter($salesChannelIds, $from, $to, $prefix);

        return array_map(static fn (array $row): array => [
            'productId' => \is_string($row['product_id']) ? Uuid::fromBytesToHex($row['product_id']) : null,
            'label' => ReportValue::text($row['label']),
            'quantity' => ReportValue::int($row['quantity']),
            'revenue' => round(ReportValue::float($row['revenue']), 2),
        ], $this->connection->fetchAllAssociative(
            'SELECT li.`product_id`, MAX(li.`label`) AS `label`, SUM(li.`quantity`) AS `quantity`, SUM(li.`total_price` / o.`currency_factor`) AS `revenue`
             FROM `order_line_item` li
             INNER JOIN `order` o ON o.`id` = li.`order_id` AND o.`version_id` = li.`order_version_id`
             LEFT JOIN `state_machine_state` s ON s.`id` = o.`state_id`
             WHERE ' . $where . ' AND li.`type` = :product AND li.`parent_id` IS NULL
             GROUP BY li.`product_id`, CASE WHEN li.`product_id` IS NULL THEN li.`label` ELSE \'\' END
             ORDER BY `revenue` DESC LIMIT ' . self::TOP_PRODUCTS,
            $parameters + ['product' => 'product'],
            ['channels' => ArrayParameterType::BINARY],
        ));
    }

    /**
     * @param list<string> $salesChannelIds
     *
     * @return array{string, array<string, mixed>}
     */
    private function filter(array $salesChannelIds, \DateTimeImmutable $from, \DateTimeImmutable $to, string $prefix): array
    {
        $like = addcslashes(trim($prefix), '%_\\') . '%';

        return [
            'o.`version_id` = :version AND o.`sales_channel_id` IN (:channels)
             AND o.`order_date_time` >= :from AND o.`order_date_time` < :to
             AND (s.`technical_name` IS NULL OR s.`technical_name` <> :cancelled)
             AND (o.`campaign_code` LIKE :like OR o.`affiliate_code` LIKE :like)',
            [
                'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'channels' => Uuid::fromHexToBytesList($salesChannelIds),
                'from' => ReportSnapshotStore::date($from->setTime(0, 0)),
                'to' => ReportSnapshotStore::date($to->setTime(0, 0)->modify('+1 day')),
                'cancelled' => 'cancelled',
                'like' => $like,
            ],
        ];
    }

    private function defaultCurrency(): string
    {
        $iso = $this->connection->fetchOne('SELECT `iso_code` FROM `currency` WHERE `id` = ?', [Uuid::fromHexToBytes(Defaults::CURRENCY)]);

        return \is_string($iso) ? $iso : 'EUR';
    }
}
