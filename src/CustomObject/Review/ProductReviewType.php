<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Review;

use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeInterface;
use Mvx\ActiveCampaign\CustomObject\Type\FieldDefinition;
use Mvx\ActiveCampaign\CustomObject\Type\SchemaDefinition;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * One record per product review of a registered customer. Every review is sent with its approval,
 * so automations can filter on `approved`.
 */
final readonly class ProductReviewType implements CustomObjectTypeInterface
{
    public const KEY = 'product_review';

    public function key(): string
    {
        return self::KEY;
    }

    public function syncEntity(): SyncEntity
    {
        return SyncEntity::ProductReview;
    }

    public function version(): int
    {
        return 1;
    }

    public function schema(): SchemaDefinition
    {
        return new SchemaDefinition('shopware-product-review', 'Product review', 'Product reviews', 'Shopware product reviews', [
            new FieldDefinition('product-id', 'Product ID'),
            new FieldDefinition('product-number', 'Product number'),
            new FieldDefinition('product-name', 'Product name'),
            new FieldDefinition('title', 'Title'),
            new FieldDefinition('content', 'Content', FieldDefinition::TEXTAREA),
            new FieldDefinition('rating', 'Rating', FieldDefinition::NUMBER, scale: 1),
            new FieldDefinition('approved', 'Approved', FieldDefinition::DROPDOWN, options: ['yes', 'no']),
            new FieldDefinition('created-at', 'Created at', FieldDefinition::DATETIME),
            new FieldDefinition('language', 'Language'),
        ]);
    }
}
