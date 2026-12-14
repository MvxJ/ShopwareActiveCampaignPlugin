<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

use Mvx\ActiveCampaign\Ecom\RowValue;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * One row of activecampaign_cart. Ids are hex, dates UTC.
 */
final readonly class CartRecord
{
    /**
     * @param array<mixed> $snapshot see CartSnapshot
     */
    public function __construct(
        public string $id,
        public string $connectionId,
        public string $salesChannelId,
        public ?string $domainId,
        public string $languageId,
        public string $currencyId,
        public string $customerId,
        public string $token,
        public array $snapshot,
        public CartStatus $status,
        public ?string $remoteId,
        public ?string $orderId,
        public int $attempts,
        public \DateTimeImmutable $lastChangeAt,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @return list<array{productId: string, quantity: int, unitPrice: int, label: string}>
     */
    public function lines(): array
    {
        $lines = [];
        foreach (\is_array($this->snapshot['lines'] ?? null) ? $this->snapshot['lines'] : [] as $line) {
            if (\is_array($line) && \is_string($line['productId'] ?? null)) {
                $lines[] = [
                    'productId' => $line['productId'],
                    'quantity' => max(1, RowValue::int($line['quantity'] ?? 1)),
                    'unitPrice' => RowValue::int($line['unitPrice'] ?? 0),
                    'label' => RowValue::string($line['label'] ?? ''),
                ];
            }
        }

        return $lines;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $snapshot = \is_string($row['snapshot']) ? json_decode($row['snapshot'], true) : null;
        $utc = new \DateTimeZone('UTC');

        return new self(
            Uuid::fromBytesToHex(RowValue::string($row['id'])),
            Uuid::fromBytesToHex(RowValue::string($row['connection_id'])),
            Uuid::fromBytesToHex(RowValue::string($row['sales_channel_id'])),
            \is_string($row['sales_channel_domain_id']) ? Uuid::fromBytesToHex($row['sales_channel_domain_id']) : null,
            Uuid::fromBytesToHex(RowValue::string($row['language_id'])),
            Uuid::fromBytesToHex(RowValue::string($row['currency_id'])),
            Uuid::fromBytesToHex(RowValue::string($row['customer_id'])),
            RowValue::string($row['context_token']),
            \is_array($snapshot) ? $snapshot : [],
            CartStatus::from(RowValue::string($row['status'])),
            \is_string($row['remote_id']) ? $row['remote_id'] : null,
            \is_string($row['order_id']) ? Uuid::fromBytesToHex($row['order_id']) : null,
            is_numeric($row['attempts']) ? RowValue::int($row['attempts']) : 0,
            new \DateTimeImmutable(RowValue::string($row['last_change_at']), $utc),
            new \DateTimeImmutable(RowValue::string($row['created_at']), $utc),
        );
    }
}
