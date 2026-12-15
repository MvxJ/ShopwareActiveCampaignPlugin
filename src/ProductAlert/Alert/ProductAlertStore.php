<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Alert;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Privacy\Erasure\EmailHasher;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Plain SQL access to activecampaign_product_alert. Status changes that must happen once (confirm,
 * notify, cancel) are conditional updates, so two workers never both win.
 */
final readonly class ProductAlertStore
{
    public const TABLE = 'activecampaign_product_alert';

    private const SELECT = 'SELECT LOWER(HEX(a.`id`)) AS `id`, LOWER(HEX(a.`connection_id`)) AS `connection_id`,
            LOWER(HEX(a.`sales_channel_id`)) AS `sales_channel_id`, LOWER(HEX(a.`product_id`)) AS `product_id`, a.`type`, a.`email`,
            LOWER(HEX(a.`customer_id`)) AS `customer_id`, LOWER(HEX(a.`language_id`)) AS `language_id`, LOWER(HEX(a.`currency_id`)) AS `currency_id`,
            a.`price_at_subscription`, a.`target_price`, a.`status`, a.`confirm_token_hash`, a.`marketing_consent`, a.`source`,
            a.`created_at`, a.`confirmed_at`, a.`notified_at`, a.`expires_at`
        FROM `activecampaign_product_alert` a';

    public function __construct(
        private Connection $connection,
        private EmailHasher $hasher,
    ) {
    }

    public function find(string $id): ?ProductAlert
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::SELECT . ' WHERE a.`id` = ?', [Uuid::fromHexToBytes($id)]);

        return $row === false ? null : ProductAlert::fromRow($row);
    }

    /**
     * The open (pending or active) alert of the person for the product, if any.
     */
    public function findOpen(AlertType $type, string $productId, string $salesChannelId, string $email): ?ProductAlert
    {
        $row = $this->connection->fetchAssociative(
            self::SELECT . ' WHERE a.`type` = ? AND a.`product_id` = ? AND a.`sales_channel_id` = ? AND a.`active_key` = ?',
            [$type->value, Uuid::fromHexToBytes($productId), Uuid::fromHexToBytes($salesChannelId), $this->hasher->hash($email)],
        );

        return $row === false ? null : ProductAlert::fromRow($row);
    }

    /**
     * Inserts the alert; an open alert of the same person, product and type (also one written at the
     * same moment by another request) is returned instead, with a new lifetime.
     *
     * @return array{alert: ProductAlert, created: bool}
     */
    public function insert(NewAlert $alert, \DateTimeImmutable $now): array
    {
        $existing = $this->findOpen($alert->type, $alert->productId, $alert->salesChannelId, $alert->email);
        if ($existing === null) {
            $id = Uuid::randomHex();
            try {
                $this->connection->insert(self::TABLE, [
                    'id' => Uuid::fromHexToBytes($id),
                    'connection_id' => Uuid::fromHexToBytes($alert->connectionId),
                    'sales_channel_id' => Uuid::fromHexToBytes($alert->salesChannelId),
                    'product_id' => Uuid::fromHexToBytes($alert->productId),
                    'product_version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                    'type' => $alert->type->value,
                    'email' => EmailHasher::normalize($alert->email),
                    'email_hash' => $this->hasher->hash($alert->email),
                    'customer_id' => $alert->customerId === null ? null : Uuid::fromHexToBytes($alert->customerId),
                    'language_id' => Uuid::fromHexToBytes($alert->languageId),
                    'currency_id' => Uuid::fromHexToBytes($alert->currencyId),
                    'price_at_subscription' => $alert->priceAtSubscription,
                    'target_price' => $alert->targetPrice,
                    'status' => $alert->status->value,
                    'confirm_token_hash' => $alert->confirmHash,
                    'marketing_consent' => $alert->marketingConsent ? 1 : 0,
                    'source' => $alert->source->value,
                    'created_at' => self::date($now),
                    'confirmed_at' => $alert->status === AlertStatus::Active ? self::date($now) : null,
                    'expires_at' => self::date($alert->expiresAt),
                ]);
                $created = $this->find($id);
                if ($created !== null) {
                    return ['alert' => $created, 'created' => true];
                }
            } catch (UniqueConstraintViolationException) {
                $existing = $this->findOpen($alert->type, $alert->productId, $alert->salesChannelId, $alert->email);
            }
        }
        if ($existing === null) {
            throw new \RuntimeException('The product alert could not be stored.');
        }

        // a repeated subscribe keeps the alert and its state, with a new lifetime and the latest wishes
        $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `expires_at` = :expires, `target_price` = COALESCE(:target, `target_price`),
                `customer_id` = COALESCE(`customer_id`, :customer), `marketing_consent` = GREATEST(`marketing_consent`, :marketing),
                `confirm_token_hash` = IF(`status` = :pending AND :hash IS NOT NULL, :hash, `confirm_token_hash`), `updated_at` = :now
             WHERE `id` = :id',
            [
                'expires' => self::date($alert->expiresAt),
                'target' => $alert->targetPrice,
                'customer' => $alert->customerId === null ? null : Uuid::fromHexToBytes($alert->customerId),
                'marketing' => $alert->marketingConsent ? 1 : 0,
                'pending' => AlertStatus::Pending->value,
                'hash' => $alert->confirmHash,
                'now' => self::date($now),
                'id' => Uuid::fromHexToBytes($existing->id),
            ],
        );

        return ['alert' => $this->find($existing->id) ?? $existing, 'created' => false];
    }

    public function confirm(string $id, \DateTimeImmutable $now, \DateTimeImmutable $expiresAt): bool
    {
        return $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = ?, `confirmed_at` = ?, `expires_at` = ?, `updated_at` = ? WHERE `id` = ? AND `status` = ?',
            [AlertStatus::Active->value, self::date($now), self::date($expiresAt), self::date($now), Uuid::fromHexToBytes($id), AlertStatus::Pending->value],
        ) > 0;
    }

    /**
     * Uses an active alert: true for exactly one caller.
     */
    public function claim(string $id, \DateTimeImmutable $now): bool
    {
        return $this->connection->executeStatement(
            'UPDATE `' . self::TABLE . '` SET `status` = ?, `notified_at` = ?, `updated_at` = ? WHERE `id` = ? AND `status` = ?',
            [AlertStatus::Notified->value, self::date($now), self::date($now), Uuid::fromHexToBytes($id), AlertStatus::Active->value],
        ) > 0;
    }

    /**
     * Cancels an open alert (of the customer, when given).
     */
    public function cancel(string $id, \DateTimeImmutable $now, ?string $customerId = null): bool
    {
        if (!Uuid::isValid($id)) {
            return false;
        }
        $sql = 'UPDATE `' . self::TABLE . '` SET `status` = ?, `confirm_token_hash` = NULL, `updated_at` = ? WHERE `id` = ? AND `status` IN (?, ?)';
        $params = [AlertStatus::Cancelled->value, self::date($now), Uuid::fromHexToBytes($id), AlertStatus::Pending->value, AlertStatus::Active->value];
        if ($customerId !== null) {
            $sql .= ' AND `customer_id` = ?';
            $params[] = Uuid::fromHexToBytes($customerId);
        }

        return $this->connection->executeStatement($sql, $params) > 0;
    }

    /**
     * Active alerts of a product in a sales channel (price drops: of the currency only).
     *
     * @return list<ProductAlert>
     */
    public function active(AlertType $type, string $productId, string $salesChannelId, ?string $currencyId = null): array
    {
        $sql = self::SELECT . ' WHERE a.`type` = ? AND a.`product_id` = ? AND a.`sales_channel_id` = ? AND a.`status` = ?';
        $params = [$type->value, Uuid::fromHexToBytes($productId), Uuid::fromHexToBytes($salesChannelId), AlertStatus::Active->value];
        if ($currencyId !== null) {
            $sql .= ' AND a.`currency_id` = ?';
            $params[] = Uuid::fromHexToBytes($currencyId);
        }

        return array_map(ProductAlert::fromRow(...), $this->connection->fetchAllAssociative($sql . ' ORDER BY a.`created_at`', $params));
    }

    /**
     * Currencies of the active price drop alerts of the product in the channel.
     *
     * @return list<string>
     */
    public function currencies(string $productId, string $salesChannelId): array
    {
        return array_values(array_filter(array_map(RowValue::string(...), $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(`currency_id`)) FROM `' . self::TABLE . '` WHERE `product_id` = ? AND `sales_channel_id` = ? AND `type` = ? AND `status` = ?',
            [Uuid::fromHexToBytes($productId), Uuid::fromHexToBytes($salesChannelId), AlertType::PriceDrop->value, AlertStatus::Active->value],
        ))));
    }

    /**
     * Products of the list somebody waits for (open alerts).
     *
     * @param list<string> $productIds
     *
     * @return list<string>
     */
    public function productsWithOpenAlerts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return array_values(array_map(RowValue::string(...), $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(`product_id`)) FROM `' . self::TABLE . '` WHERE `product_id` IN (:ids) AND `status` IN (:statuses)',
            ['ids' => Uuid::fromHexToBytesList($productIds), 'statuses' => [AlertStatus::Pending->value, AlertStatus::Active->value]],
            ['ids' => ArrayParameterType::BINARY, 'statuses' => ArrayParameterType::STRING],
        )));
    }

    public function countOpenOfCustomer(string $customerId): int
    {
        return RowValue::int($this->connection->fetchOne(
            'SELECT COUNT(*) FROM `' . self::TABLE . '` WHERE `customer_id` = ? AND `status` IN (?, ?)',
            [Uuid::fromHexToBytes($customerId), AlertStatus::Pending->value, AlertStatus::Active->value],
        ));
    }

    /**
     * Open alerts of a customer in a sales channel, newest first, with the product name.
     *
     * @return list<array{alert: ProductAlert, productName: ?string}>
     */
    public function ofCustomer(string $customerId, string $salesChannelId, string $languageId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            str_replace(' FROM ', ', ' . self::productName('a') . ' AS `product_name` FROM ', self::SELECT)
            . ' WHERE a.`customer_id` = :customer AND a.`sales_channel_id` = :channel AND a.`status` IN (:pending, :active) ORDER BY a.`created_at` DESC',
            [
                'customer' => Uuid::fromHexToBytes($customerId),
                'channel' => Uuid::fromHexToBytes($salesChannelId),
                'pending' => AlertStatus::Pending->value,
                'active' => AlertStatus::Active->value,
                'language' => Uuid::fromHexToBytes($languageId),
                'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
            ],
        );

        return array_map(static fn (array $row): array => ['alert' => ProductAlert::fromRow($row), 'productName' => RowValue::nullableString($row['product_name'])], $rows);
    }

    /**
     * Administration list of a connection with filters (type, status, product, sales channel).
     *
     * @param array{type?: ?string, status?: ?string, productId?: ?string, salesChannelId?: ?string} $filter
     *
     * @return array{total: int, alerts: list<array<string, mixed>>}
     */
    public function search(string $connectionId, array $filter, int $limit, int $offset): array
    {
        $where = ['a.`connection_id` = :connection'];
        $params = [
            'connection' => Uuid::fromHexToBytes($connectionId),
            'language' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
            'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
        ];
        $type = AlertType::tryFrom((string) ($filter['type'] ?? ''));
        if ($type !== null) {
            $where[] = 'a.`type` = :type';
            $params['type'] = $type->value;
        }
        $status = AlertStatus::tryFrom((string) ($filter['status'] ?? ''));
        if ($status !== null) {
            $where[] = 'a.`status` = :status';
            $params['status'] = $status->value;
        }
        foreach (['productId' => 'product_id', 'salesChannelId' => 'sales_channel_id'] as $key => $column) {
            $value = strtolower((string) ($filter[$key] ?? ''));
            if (Uuid::isValid($value)) {
                $where[] = 'a.`' . $column . '` = :' . $key;
                $params[$key] = Uuid::fromHexToBytes($value);
            }
        }
        $condition = implode(' AND ', $where);

        $total = RowValue::int($this->connection->fetchOne('SELECT COUNT(*) FROM `' . self::TABLE . '` a WHERE ' . $condition, $params));
        $rows = $this->connection->fetchAllAssociative(
            str_replace(' FROM ', ', ' . self::productName('a') . ' AS `product_name`,
                (SELECT COALESCE(p.`product_number`, parent.`product_number`) FROM `product` p LEFT JOIN `product` parent ON parent.`id` = p.`parent_id` AND parent.`version_id` = p.`version_id`
                    WHERE p.`id` = a.`product_id` AND p.`version_id` = a.`product_version_id`) AS `product_number` FROM ', self::SELECT)
            . ' WHERE ' . $condition . ' ORDER BY a.`created_at` DESC LIMIT ' . max(1, min(500, $limit)) . ' OFFSET ' . max(0, $offset),
            $params,
        );

        return ['total' => $total, 'alerts' => array_map(static function (array $row): array {
            $alert = ProductAlert::fromRow($row);

            return [
                'id' => $alert->id,
                'type' => $alert->type->value,
                'status' => $alert->status->value,
                'email' => $alert->email,
                'customerId' => $alert->customerId,
                'salesChannelId' => $alert->salesChannelId,
                'productId' => $alert->productId,
                'productName' => RowValue::nullableString($row['product_name']),
                'productNumber' => RowValue::nullableString($row['product_number']),
                'priceAtSubscription' => $alert->priceAtSubscription,
                'targetPrice' => $alert->targetPrice,
                'marketingConsent' => $alert->marketingConsent,
                'source' => $alert->source->value,
                'createdAt' => $alert->createdAt->format(\DATE_ATOM),
                'confirmedAt' => $alert->confirmedAt?->format(\DATE_ATOM),
                'notifiedAt' => $alert->notifiedAt?->format(\DATE_ATOM),
                'expiresAt' => $alert->expiresAt->format(\DATE_ATOM),
            ];
        }, $rows)];
    }

    /**
     * Products with the most open alerts of a connection.
     *
     * @return list<array{productId: string, productName: ?string, backInStock: int, priceDrop: int}>
     */
    public function topProducts(string $connectionId, int $limit = 10): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(t.`product_id`)) AS `product_id`, t.`back_in_stock`, t.`price_drop`, ' . self::productName('t') . ' AS `product_name`
             FROM (SELECT a.`product_id`, a.`product_version_id`, SUM(a.`type` = :bis) AS `back_in_stock`, SUM(a.`type` = :drop) AS `price_drop`, COUNT(*) AS `total`
                   FROM `' . self::TABLE . '` a WHERE a.`connection_id` = :connection AND a.`status` IN (:pending, :active)
                   GROUP BY a.`product_id`, a.`product_version_id` ORDER BY `total` DESC LIMIT ' . max(1, $limit) . ') t
             ORDER BY t.`total` DESC',
            [
                'connection' => Uuid::fromHexToBytes($connectionId),
                'bis' => AlertType::BackInStock->value,
                'drop' => AlertType::PriceDrop->value,
                'pending' => AlertStatus::Pending->value,
                'active' => AlertStatus::Active->value,
                'language' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
                'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
            ],
        );

        return array_map(static fn (array $row): array => [
            'productId' => RowValue::string($row['product_id']),
            'productName' => RowValue::nullableString($row['product_name']),
            'backInStock' => RowValue::int($row['back_in_stock']),
            'priceDrop' => RowValue::int($row['price_drop']),
        ], $rows);
    }

    public static function date(\DateTimeInterface $date): string
    {
        return \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    /**
     * Product name in :language (fallback: the system language :system, then the parent's).
     */
    private static function productName(string $alias): string
    {
        return '(SELECT COALESCE(
                    (SELECT pt.`name` FROM `product_translation` pt WHERE pt.`product_id` = ' . $alias . '.`product_id` AND pt.`product_version_id` = ' . $alias . '.`product_version_id` AND pt.`language_id` = :language AND pt.`name` IS NOT NULL),
                    (SELECT pt.`name` FROM `product_translation` pt WHERE pt.`product_id` = ' . $alias . '.`product_id` AND pt.`product_version_id` = ' . $alias . '.`product_version_id` AND pt.`language_id` = :system AND pt.`name` IS NOT NULL),
                    (SELECT pt.`name` FROM `product` p INNER JOIN `product_translation` pt ON pt.`product_id` = p.`parent_id` AND pt.`product_version_id` = p.`version_id`
                        WHERE p.`id` = ' . $alias . '.`product_id` AND p.`version_id` = ' . $alias . '.`product_version_id` AND pt.`language_id` IN (:language, :system) AND pt.`name` IS NOT NULL
                        ORDER BY pt.`language_id` = :language DESC LIMIT 1)))';
    }
}
