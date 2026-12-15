<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Alert;

/**
 * A validated subscription to store.
 */
final readonly class NewAlert
{
    public function __construct(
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
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
