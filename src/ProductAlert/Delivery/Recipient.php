<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

/**
 * A person to notify: from an alert (alertId) or from a wishlist (no alert).
 */
final readonly class Recipient
{
    public function __construct(
        public string $email,
        public string $languageId,
        public ?string $alertId,
        public ?float $oldPrice,
    ) {
    }
}
