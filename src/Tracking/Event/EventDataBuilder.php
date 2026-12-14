<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Event;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\EventTracking\EventTrackingClient;
use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventOccurred;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * The "eventdata" text shown on the contact's activity stream. It holds no personal data: product
 * numbers and names, category names, the search term, quantities, order numbers and totals. At most
 * one query per event.
 */
final readonly class EventDataBuilder
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function build(BusinessEventOccurred $event): ?string
    {
        $data = $event->data;
        $text = match ($event->event) {
            BusinessEvent::ProductViewed, BusinessEvent::WishlistAdded, BusinessEvent::ReviewSubmitted => $this->product($data),
            BusinessEvent::AddedToCart => self::join([$this->product($data), self::quantity($data)]),
            BusinessEvent::CategoryViewed => $this->category($data, $event->context->getLanguageId()),
            BusinessEvent::Search => self::string($data, 'term'),
            BusinessEvent::CheckoutStarted => self::join([self::string($data, 'amountTotal'), self::string($data, 'currency')]),
            BusinessEvent::OrderPlaced => $this->order($event->subjectId),
            default => null,
        };

        return self::truncate($text);
    }

    public static function truncate(?string $text): ?string
    {
        $text = $text === null ? '' : trim((string) preg_replace('/\s+/u', ' ', $text));

        return $text === '' ? null : mb_substr($text, 0, EventTrackingClient::MAX_DATA_LENGTH);
    }

    /**
     * @param array<string, scalar|null> $data
     */
    private function product(array $data): ?string
    {
        $productId = self::string($data, 'productId');
        $number = self::string($data, 'productNumber');
        if ($number === null && $productId !== null && Uuid::isValid($productId)) {
            $found = $this->connection->fetchOne(
                'SELECT `product_number` FROM `product` WHERE `id` = :id AND `version_id` = :version',
                ['id' => Uuid::fromHexToBytes($productId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            );
            $number = \is_string($found) ? $found : null;
        }

        return self::join([$number, self::string($data, 'label')]);
    }

    /**
     * @param array<string, scalar|null> $data
     */
    private function category(array $data, string $languageId): ?string
    {
        $categoryId = self::string($data, 'categoryId');
        if ($categoryId === null || !Uuid::isValid($categoryId)) {
            return null;
        }

        $name = $this->connection->fetchOne(
            'SELECT `name` FROM `category_translation`
             WHERE `category_id` = :id AND `category_version_id` = :version AND `language_id` IN (:language, :default) AND `name` IS NOT NULL
             ORDER BY `language_id` = :language DESC LIMIT 1',
            [
                'id' => Uuid::fromHexToBytes($categoryId),
                'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'language' => Uuid::fromHexToBytes($languageId),
                'default' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
            ],
        );

        return \is_string($name) ? $name : null;
    }

    private function order(string $orderId): ?string
    {
        if (!Uuid::isValid($orderId)) {
            return null;
        }

        $row = $this->connection->fetchAssociative(
            'SELECT o.`order_number`, o.`amount_total`, c.`iso_code`
             FROM `order` o LEFT JOIN `currency` c ON c.`id` = o.`currency_id`
             WHERE o.`id` = :id AND o.`version_id` = :version',
            ['id' => Uuid::fromHexToBytes($orderId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        if ($row === false) {
            return null;
        }

        return self::join([
            \is_string($row['order_number']) ? '#' . $row['order_number'] : null,
            is_numeric($row['amount_total']) ? number_format((float) $row['amount_total'], 2, '.', '') : null,
            \is_string($row['iso_code']) ? $row['iso_code'] : null,
        ]);
    }

    /**
     * @param array<string, scalar|null> $data
     */
    private static function quantity(array $data): ?string
    {
        $quantity = $data['quantity'] ?? null;

        return \is_int($quantity) && $quantity > 0 ? '×' . $quantity : null;
    }

    /**
     * @param array<string, scalar|null> $data
     */
    private static function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return \is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /**
     * @param list<string|null> $parts
     */
    private static function join(array $parts): ?string
    {
        $parts = array_filter($parts, static fn (?string $part): bool => $part !== null && $part !== '');

        return $parts === [] ? null : implode(' ', $parts);
    }
}
