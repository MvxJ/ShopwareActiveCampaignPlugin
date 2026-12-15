<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Order;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Ecom\Product\ProductLineEnricher;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Ecom\Settings\EcomSettings;
use Mvx\ActiveCampaign\Ecom\Settings\EcomSettingsProvider;
use Mvx\ActiveCampaign\Ecom\Url\StorefrontUrlResolver;
use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\Payload\PayloadDraft;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * DeepData e-commerce order of a Shopware order (live version). Payload:
 * `{order: {ecomOrder attributes without customerid}, customerId, delete}`; the writer resolves the
 * e-commerce customer. Amounts in the order's currency (OrderAmounts), states through
 * OrderStateMapper, `source` 0 for orders placed before the start of the live sync.
 *
 * Everything is read from stored data only (no clock), so a payload changes only with the order:
 * the update date is the latest state change of the order, its payments and deliveries.
 *
 * Orders that a migration in parallel mode found in the DeepData connection of another integration
 * (sync state reference `legacyParallel`) are skipped, so their revenue is not counted twice.
 *
 * Queries per batch: legacy orders 1, orders 1, lines 1, payments 1, deliveries 1, refunds 1, state history 1,
 * domains 1, plus the ProductLineEnricher's per sales channel and language.
 */
final readonly class EcomOrderBuilder implements PayloadBuilderInterface
{
    public function __construct(
        private Connection $connection,
        private EcomSettingsProvider $settings,
        private StorefrontUrlResolver $urls,
        private ProductLineEnricher $enricher,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Order;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::EcomOrder;
    }

    public function module(): Module
    {
        return Module::DeepData;
    }

    public function build(array $entityIds, ConnectionEntity $connection, Context $context): array
    {
        if ($entityIds === []) {
            return [];
        }
        $settings = $this->settings->forConnection($connection->getId());
        $params = ['ids' => Uuid::fromHexToBytesList($entityIds), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)];
        $types = ['ids' => ArrayParameterType::BINARY];

        $orders = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.`id`)) AS `id`, o.`order_number`, LOWER(HEX(o.`sales_channel_id`)) AS `channel`,
                LOWER(HEX(o.`language_id`)) AS `language`, LOWER(HEX(o.`currency_id`)) AS `currency_id`, cur.`iso_code` AS `currency`,
                o.`order_date_time`, o.`amount_total`, o.`shipping_total`, o.`price`, o.`deep_link_code`, s.`technical_name` AS `state`,
                oc.`email`, LOWER(HEX(oc.`customer_id`)) AS `customer_id`
             FROM `order` o
             JOIN `currency` cur ON cur.`id` = o.`currency_id`
             JOIN `state_machine_state` s ON s.`id` = o.`state_id`
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             WHERE o.`id` IN (:ids) AND o.`version_id` = :live',
            $params,
            $types,
        );
        if ($orders === []) {
            return [];
        }

        $lines = $this->group($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`order_id`)) AS `order_id`, `type`, LOWER(HEX(`product_id`)) AS `product_id`, `referenced_id`, `label`,
                `quantity`, `unit_price`, `total_price`, `payload`
             FROM `order_line_item`
             WHERE `order_id` IN (:ids) AND `order_version_id` = :live AND `parent_id` IS NULL AND `type` IN (\'product\', \'promotion\')
             ORDER BY `position`, `id`',
            $params,
            $types,
        ));
        $payments = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(t.`order_id`)), s.`technical_name` FROM `order_transaction` t JOIN `state_machine_state` s ON s.`id` = t.`state_id`
             WHERE t.`order_id` IN (:ids) AND t.`order_version_id` = :live ORDER BY t.`created_at`, t.`id`',
            $params,
            $types,
        );
        $shippingMethods = $this->shippingMethods($params);
        $refunds = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(t.`order_id`)), SUM(JSON_EXTRACT(r.`amount`, \'$.totalPrice\'))
             FROM `order_transaction_capture_refund` r
             JOIN `state_machine_state` rs ON rs.`id` = r.`state_id` AND rs.`technical_name` = \'completed\'
             JOIN `order_transaction_capture` c ON c.`id` = r.`capture_id`
             JOIN `order_transaction` t ON t.`id` = c.`order_transaction_id` AND t.`version_id` = c.`order_transaction_version_id`
             WHERE t.`order_id` IN (:ids) AND t.`order_version_id` = :live
             GROUP BY t.`order_id`',
            $params,
            $types,
        );
        $updated = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(x.`order_id`)), MAX(h.`created_at`) FROM (
                SELECT o.`id` AS `order_id`, o.`id` AS `ref`, \'order\' AS `entity` FROM `order` o WHERE o.`id` IN (:ids) AND o.`version_id` = :live
                UNION ALL SELECT t.`order_id`, t.`id`, \'order_transaction\' FROM `order_transaction` t WHERE t.`order_id` IN (:ids) AND t.`order_version_id` = :live
                UNION ALL SELECT d.`order_id`, d.`id`, \'order_delivery\' FROM `order_delivery` d WHERE d.`order_id` IN (:ids) AND d.`order_version_id` = :live
             ) x JOIN `state_machine_history` h ON h.`referenced_id` = x.`ref` AND h.`entity_name` = x.`entity`
             GROUP BY x.`order_id`',
            $params,
            $types,
        );
        $legacy = array_flip(array_values(array_filter($this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`entity_id`)) FROM `' . SyncStateStore::TABLE . '`
             WHERE `connection_id` = :connectionId AND `entity_name` = :entity AND `remote_type` = :remoteType AND `entity_id` IN (:ids)
               AND JSON_UNQUOTE(JSON_EXTRACT(`remote_refs`, \'$.legacyParallel\')) = \'true\'',
            ['connectionId' => Uuid::fromHexToBytes($connection->getId()), 'entity' => SyncEntity::Order->value, 'remoteType' => RemoteType::EcomOrder->value, 'ids' => $params['ids']],
            $types,
        ), 'is_string')));
        $domains = $this->urls->load(array_values(array_unique(array_map(static fn (array $order): string => RowValue::string($order['channel']), $orders))));

        $products = [];
        foreach ($orders as $order) {
            foreach ($lines[RowValue::string($order['id'])] ?? [] as $line) {
                if ($line['type'] === 'product' && \is_string($line['product_id'])) {
                    $key = RowValue::string($order['channel']) . ':' . RowValue::string($order['language']);
                    $products[$key]['ids'][] = $line['product_id'];
                    $products[$key]['order'] = $order;
                }
            }
        }
        $enriched = [];
        foreach ($products as $key => $group) {
            $order = $group['order'];
            $domain = $domains->match(RowValue::string($order['channel']), RowValue::string($order['language']), RowValue::string($order['currency_id']));
            $enriched[$key] = $this->enricher->enrich($group['ids'], RowValue::string($order['channel']), RowValue::string($order['language']), $domain['url'] ?? null);
        }

        $results = [];
        foreach ($orders as $order) {
            $id = RowValue::string($order['id']);
            if (isset($legacy[$id])) {
                $results[$id] = new SkipReason(SkipReason::MIGRATED_LEGACY);

                continue;
            }
            $domain = $domains->match(RowValue::string($order['channel']), RowValue::string($order['language']), RowValue::string($order['currency_id']));
            $results[$id] = $this->payload(
                $order,
                $lines[$id] ?? [],
                $enriched[RowValue::string($order['channel']) . ':' . RowValue::string($order['language'])] ?? [],
                \is_string($payments[$id] ?? null) ? $payments[$id] : null,
                $shippingMethods[$id] ?? null,
                OrderAmounts::cents(is_numeric($refunds[$id] ?? null) ? RowValue::float($refunds[$id]) : 0.0),
                \is_string($updated[$id] ?? null) ? $updated[$id] : null,
                $domain['url'] ?? null,
                $settings,
            );
        }

        return $results;
    }

    /**
     * @param array<string, mixed>                    $order
     * @param list<array<string, mixed>>              $lines
     * @param array<string, \Mvx\ActiveCampaign\Ecom\Product\ProductLine> $enriched
     */
    private function payload(
        array $order,
        array $lines,
        array $enriched,
        ?string $paymentState,
        ?string $shippingMethod,
        int $refunded,
        ?string $updatedAt,
        ?string $baseUrl,
        EcomSettings $settings,
    ): PayloadDraft|SkipReason {
        $email = mb_strtolower(trim(\is_string($order['email']) ? $order['email'] : ''));
        $orderDate = self::utc(RowValue::string($order['order_date_time']));
        $productLines = array_values(array_filter($lines, static fn (array $line): bool => $line['type'] === 'product'));

        $skip = match (true) {
            $email === '' => SkipReason::NO_EMAIL,
            !\is_string($order['customer_id']) => SkipReason::NO_CUSTOMER,
            $settings->deepDataConnectionId === null => SkipReason::NO_DEEP_DATA_CONNECTION,
            $settings->isBeforeImportWindow($orderDate) => SkipReason::BEFORE_IMPORT_WINDOW,
            $productLines === [] => SkipReason::ZERO_LINES,
            default => null,
        };
        if ($skip !== null) {
            return new SkipReason($skip);
        }

        $promotions = $discounts = [];
        foreach ($lines as $line) {
            if ($line['type'] !== 'promotion') {
                continue;
            }
            $linePayload = self::json($line['payload']);
            $promotions[] = RowValue::float($line['total_price']);
            $discounts[] = [
                'name' => RowValue::string($line['label']),
                'type' => ($linePayload['discountScope'] ?? null) === 'delivery' ? 'shipping' : 'order',
                'discountAmount' => abs(OrderAmounts::cents(RowValue::float($line['total_price']))),
            ];
        }

        $amounts = OrderAmounts::fromOrder(RowValue::float($order['amount_total']), RowValue::float($order['shipping_total']), self::json($order['price']), $promotions);
        // @todo partially refunded payments without refund records keep the full total
        $amounts = OrderStateMapper::map(RowValue::string($order['state']), $paymentState, $amounts, $refunded, $settings->cancelledMode);

        $products = [];
        foreach ($productLines as $line) {
            $productId = \is_string($line['product_id']) ? $line['product_id'] : RowValue::string($line['referenced_id']);
            $info = $enriched[$productId] ?? null;
            $linePayload = self::json($line['payload']);
            $products[] = array_filter([
                'externalid' => $productId,
                'name' => RowValue::string($line['label']),
                'price' => OrderAmounts::cents(RowValue::float($line['unit_price'])),
                'quantity' => RowValue::int($line['quantity']),
                'sku' => \is_string($linePayload['productNumber'] ?? null) ? $linePayload['productNumber'] : $info?->productNumber,
                'category' => $info?->category,
                'imageUrl' => $info?->imageUrl,
                'productUrl' => $info?->productUrl,
            ], static fn (mixed $value): bool => $value !== null);
        }

        $ecomOrder = array_filter([
            'externalid' => RowValue::string($order['id']),
            'orderNumber' => \is_string($order['order_number']) ? $order['order_number'] : null,
            'email' => $email,
            'connectionid' => $settings->deepDataConnectionId,
            'source' => $settings->isHistorical($orderDate) ? 0 : 1,
            'totalPrice' => $amounts->total ?? 0,
            'taxAmount' => $amounts->tax ?? 0,
            'shippingAmount' => $amounts->shipping ?? 0,
            'discountAmount' => $amounts->discount ?? 0,
            'currency' => RowValue::string($order['currency']),
            'orderUrl' => $baseUrl !== null && \is_string($order['deep_link_code']) ? $baseUrl . '/account/order/' . $order['deep_link_code'] : null,
            'externalCreatedDate' => $orderDate->format(\DATE_ATOM),
            'externalUpdatedDate' => ($updatedAt === null ? $orderDate : self::utc($updatedAt))->format(\DATE_ATOM),
            'shippingMethod' => $shippingMethod,
            'orderDiscounts' => $discounts === [] ? null : $discounts,
            'orderProducts' => $products,
        ], static fn (mixed $value): bool => $value !== null);

        return new PayloadDraft(RowValue::string($order['channel']), [
            'order' => $ecomOrder,
            'customerId' => RowValue::string($order['customer_id']),
            'delete' => $amounts === null,
        ]);
    }

    /**
     * Name of the first delivery's shipping method in the order's language.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, string>
     */
    private function shippingMethods(array $params): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(d.`order_id`)) AS `id`, COALESCE(own.`name`, sys.`name`) AS `name`
             FROM `order_delivery` d
             JOIN `order` o ON o.`id` = d.`order_id` AND o.`version_id` = d.`order_version_id`
             LEFT JOIN `shipping_method_translation` own ON own.`shipping_method_id` = d.`shipping_method_id` AND own.`language_id` = o.`language_id`
             LEFT JOIN `shipping_method_translation` sys ON sys.`shipping_method_id` = d.`shipping_method_id` AND sys.`language_id` = :system
             WHERE d.`order_id` IN (:ids) AND d.`order_version_id` = :live
             ORDER BY d.`created_at` DESC, d.`id` DESC',
            $params + ['system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
            ['ids' => ArrayParameterType::BINARY],
        );
        $names = [];
        foreach ($rows as $row) {
            if (\is_string($row['name'])) {
                // ordered newest first: the first delivery wins
                $names[RowValue::string($row['id'])] = $row['name'];
            }
        }

        return $names;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function group(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[RowValue::string($row['order_id'])][] = $row;
        }

        return $grouped;
    }

    /**
     * @return array<mixed>
     */
    private static function json(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($decoded) ? $decoded : [];
    }

    private static function utc(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
    }
}
