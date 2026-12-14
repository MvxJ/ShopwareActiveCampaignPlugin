<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State\Entity;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerWishlistProduct\CustomerWishlistProductDefinition;
use Shopware\Core\Checkout\Customer\CustomerDefinition;
use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Content\Newsletter\Aggregate\NewsletterRecipient\NewsletterRecipientDefinition;
use Shopware\Core\Content\Product\Aggregate\ProductReview\ProductReviewDefinition;
use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Field;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\WriteProtected;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ReferenceVersionField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Read model of activecampaign_sync_state for the Admin API. Every field is write protected:
 * only the plugin (system scope, usually SyncStateStore) writes sync state.
 */
final class SyncStateDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'activecampaign_sync_state';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return SyncStateEntity::class;
    }

    public function getCollectionClass(): string
    {
        return SyncStateCollection::class;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaults(): array
    {
        return ['status' => SyncStatus::Pending->value, 'attempts' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection(array_map(self::protect(...), [
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('connection_id', 'connectionId', ConnectionDefinition::class))->addFlags(new Required()),
            (new StringField('entity_name', 'entityName', 64))->addFlags(new Required()),
            (new IdField('entity_id', 'entityId'))->addFlags(new Required()),
            new FkField('customer_id', 'customerId', CustomerDefinition::class),
            new FkField('newsletter_recipient_id', 'newsletterRecipientId', NewsletterRecipientDefinition::class),
            new FkField('order_id', 'orderId', OrderDefinition::class),
            new ReferenceVersionField(OrderDefinition::class, 'order_version_id'),
            new FkField('product_id', 'productId', ProductDefinition::class),
            new ReferenceVersionField(ProductDefinition::class, 'product_version_id'),
            new FkField('customer_wishlist_product_id', 'customerWishlistProductId', CustomerWishlistProductDefinition::class),
            new FkField('product_review_id', 'productReviewId', ProductReviewDefinition::class),
            (new StringField('remote_type', 'remoteType', 32))->addFlags(new Required()),
            new StringField('remote_id', 'remoteId', 64),
            new JsonField('remote_refs', 'remoteRefs'),
            new StringField('payload_hash', 'payloadHash', 64),
            new StringField('pending_hash', 'pendingHash', 64),
            (new StringField('status', 'status', 16))->addFlags(new Required()),
            new IntField('attempts', 'attempts', 0, 65535),
            new StringField('last_error_code', 'lastErrorCode', 64),
            new StringField('last_error', 'lastError', 1024),
            new DateTimeField('next_attempt_at', 'nextAttemptAt'),
            new DateTimeField('queued_at', 'queuedAt'),
            new DateTimeField('synced_at', 'syncedAt'),
            new ManyToOneAssociationField('connection', 'connection_id', ConnectionDefinition::class, 'id', false),
            new ManyToOneAssociationField('customer', 'customer_id', CustomerDefinition::class, 'id', false),
            new ManyToOneAssociationField('newsletterRecipient', 'newsletter_recipient_id', NewsletterRecipientDefinition::class, 'id', false),
            new ManyToOneAssociationField('order', 'order_id', OrderDefinition::class, 'id', false),
            new ManyToOneAssociationField('product', 'product_id', ProductDefinition::class, 'id', false),
            new ManyToOneAssociationField('customerWishlistProduct', 'customer_wishlist_product_id', CustomerWishlistProductDefinition::class, 'id', false),
            new ManyToOneAssociationField('productReview', 'product_review_id', ProductReviewDefinition::class, 'id', false),
        ]));
    }

    private static function protect(Field $field): Field
    {
        return $field->addFlags(new ApiAware(AdminApiSource::class), new WriteProtected(Context::SYSTEM_SCOPE));
    }
}
