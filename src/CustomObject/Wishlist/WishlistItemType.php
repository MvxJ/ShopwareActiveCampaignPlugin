<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Wishlist;

use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeInterface;
use Mvx\ActiveCampaign\CustomObject\Type\FieldDefinition;
use Mvx\ActiveCampaign\CustomObject\Type\SchemaDefinition;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * One record per product on a customer's wishlist.
 */
final readonly class WishlistItemType implements CustomObjectTypeInterface
{
    public const KEY = 'wishlist_item';

    public function key(): string
    {
        return self::KEY;
    }

    public function syncEntity(): SyncEntity
    {
        return SyncEntity::WishlistProduct;
    }

    public function version(): int
    {
        return 1;
    }

    public function schema(): SchemaDefinition
    {
        return new SchemaDefinition('shopware-wishlist-item', 'Wishlist item', 'Wishlist items', 'Products on Shopware wishlists', [
            new FieldDefinition('product-id', 'Product ID'),
            new FieldDefinition('product-number', 'Product number'),
            new FieldDefinition('product-name', 'Product name'),
            new FieldDefinition('product-url', 'Product URL'),
            new FieldDefinition('price', 'Price', FieldDefinition::NUMBER, scale: 2),
            new FieldDefinition('currency', 'Currency'),
            new FieldDefinition('added-at', 'Added at', FieldDefinition::DATETIME),
            new FieldDefinition('sales-channel', 'Sales channel'),
        ]);
    }
}
