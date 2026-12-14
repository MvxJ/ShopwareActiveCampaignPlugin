<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State;

/**
 * Shopware entities that have a sync state. Each one has its own foreign key column in
 * activecampaign_sync_state; versioned entities also have a version column (always the live version).
 */
enum SyncEntity: string
{
    case Customer = 'customer';
    case NewsletterRecipient = 'newsletter_recipient';
    case Order = 'order';
    case Product = 'product';
    case WishlistProduct = 'customer_wishlist_product';
    case ProductReview = 'product_review';

    public function fkColumn(): string
    {
        return $this->value . '_id';
    }

    public function versionColumn(): ?string
    {
        return match ($this) {
            self::Order, self::Product => $this->value . '_version_id',
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function fkColumns(): array
    {
        return array_map(static fn (self $entity): string => $entity->fkColumn(), self::cases());
    }
}
