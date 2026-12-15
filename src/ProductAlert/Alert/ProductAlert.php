<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Alert;

use Mvx\ActiveCampaign\Ecom\RowValue;

/**
 * One stored product alert (row of activecampaign_product_alert), ids in hex.
 */
final readonly class ProductAlert
{
    public function __construct(
        public string $id,
        public string $connectionId,
        public string $salesChannelId,
        public string $productId,
        public AlertType $type,
        public string $email,
        public ?string $customerId,
        public string $languageId,
        public string $currencyId,
        public ?float $priceAtSubscription,
        public ?float $targetPrice,
        public AlertStatus $status,
        public ?string $confirmHash,
        public bool $marketingConsent,
        public AlertSource $source,
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $confirmedAt,
        public ?\DateTimeImmutable $notifiedAt,
        public \DateTimeImmutable $expiresAt,
    ) {
    }

    /**
     * @param array<string, mixed> $row columns with hex ids (see ProductAlertStore::SELECT)
     */
    public static function fromRow(array $row): self
    {
        $date = static fn (mixed $value): ?\DateTimeImmutable => \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
        $price = static fn (mixed $value): ?float => is_numeric($value) ? (float) $value : null;

        return new self(
            RowValue::string($row['id']),
            RowValue::string($row['connection_id']),
            RowValue::string($row['sales_channel_id']),
            RowValue::string($row['product_id']),
            AlertType::from(RowValue::string($row['type'])),
            RowValue::string($row['email']),
            \is_string($row['customer_id'] ?? null) && $row['customer_id'] !== '' ? $row['customer_id'] : null,
            RowValue::string($row['language_id']),
            RowValue::string($row['currency_id']),
            $price($row['price_at_subscription'] ?? null),
            $price($row['target_price'] ?? null),
            AlertStatus::from(RowValue::string($row['status'])),
            \is_string($row['confirm_token_hash'] ?? null) ? $row['confirm_token_hash'] : null,
            (bool) $row['marketing_consent'],
            AlertSource::from(RowValue::string($row['source'])),
            $date($row['created_at']) ?? new \DateTimeImmutable(),
            $date($row['confirmed_at'] ?? null),
            $date($row['notified_at'] ?? null),
            $date($row['expires_at']) ?? new \DateTimeImmutable(),
        );
    }
}
