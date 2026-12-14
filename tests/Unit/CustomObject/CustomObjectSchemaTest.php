<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\CustomObject;

use Mvx\ActiveCampaign\Api\Resource\CustomObject\CustomObjectSchema;
use Mvx\ActiveCampaign\CustomObject\Delete\DeleteCustomObjectRecordsMessage;
use Mvx\ActiveCampaign\CustomObject\Review\ProductReviewType;
use Mvx\ActiveCampaign\CustomObject\Schema\SchemaProvisioner;
use Mvx\ActiveCampaign\CustomObject\Settings\CustomObjectSettings;
use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeRegistry;
use Mvx\ActiveCampaign\CustomObject\Type\FieldDefinition;
use Mvx\ActiveCampaign\CustomObject\Type\SchemaDefinition;
use Mvx\ActiveCampaign\CustomObject\Wishlist\WishlistItemType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaDefinition::class)]
#[CoversClass(FieldDefinition::class)]
#[CoversClass(SchemaProvisioner::class)]
#[CoversClass(CustomObjectSettings::class)]
#[CoversClass(CustomObjectTypeRegistry::class)]
#[CoversClass(DeleteCustomObjectRecordsMessage::class)]
final class CustomObjectSchemaTest extends TestCase
{
    public function testSchemasArePrivateWithAContactRelationAndValidFields(): void
    {
        $registry = new CustomObjectTypeRegistry([new WishlistItemType(), new ProductReviewType()]);
        static::assertSame(['product_review', 'wishlist_item'], array_keys($registry->all()));
        static::assertSame(WishlistItemType::KEY, $registry->forEntity(SyncEntity::WishlistProduct)?->key());
        static::assertNull($registry->forEntity(SyncEntity::Customer));

        foreach ($registry->all() as $type) {
            $schema = $type->schema()->toArray();
            static::assertStringStartsWith('shopware-', \is_string($schema['slug']) ? $schema['slug'] : '');
            static::assertSame([['id' => 'primary-contact', 'namespace' => 'contacts', 'hasMany' => false]], $schema['relationships']);
            $ids = array_map(static fn (FieldDefinition $field): string => $field->normalizedId(), $type->schema()->fields);
            static::assertSame($ids, array_values(array_unique($ids)), 'field ids are unique ("-" equals "_")');
        }
        $review = (new ProductReviewType())->schema()->toArray();
        static::assertContains(
            ['id' => 'approved', 'labels' => ['singular' => 'Approved', 'plural' => 'Approved'], 'type' => 'dropdown', 'isRequired' => false, 'options' => [['value' => 'yes'], ['value' => 'no']]],
            \is_array($review['fields']) ? $review['fields'] : [],
        );
    }

    public function testInvalidFieldIdsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new FieldDefinition('product id', 'Product');
    }

    public function testAnUpToDateSchemaNeedsNoUpdate(): void
    {
        $definition = (new WishlistItemType())->schema();
        $remote = self::remote(array_map(static fn (FieldDefinition $field): array => $field->toArray(), $definition->fields), true);

        static::assertNull(SchemaProvisioner::conflict($remote, $definition));
        static::assertNull(SchemaProvisioner::upgrade($remote, $definition));
    }

    public function testUpgradeKeepsForeignFieldsAndAddsOnlyMissingOnes(): void
    {
        $definition = (new WishlistItemType())->schema();
        $remote = self::remote([
            ['id' => 'product_id', 'labels' => ['singular' => 'Product'], 'type' => 'text', 'createdTimestamp' => 'x'],
            ['id' => 'merchant-note', 'labels' => ['singular' => 'Note'], 'type' => 'textarea'],
        ], false);

        $update = SchemaProvisioner::upgrade($remote, $definition);
        static::assertIsArray($update);
        static::assertIsArray($update['fields']);
        $ids = array_map(static fn (mixed $field): mixed => \is_array($field) ? $field['id'] : null, $update['fields']);
        static::assertSame(['product_id', 'merchant-note', 'product-number', 'product-name', 'product-url', 'price', 'currency', 'added-at', 'sales-channel'], $ids, 'nothing is removed, "product-id" exists as "product_id"');
        static::assertSame(['id' => 'product_id', 'labels' => ['singular' => 'Product'], 'type' => 'text'], $update['fields'][0], 'read-only attributes are not sent back');
        static::assertSame([SchemaDefinition::relationship()], $update['relationships'], 'the contact relation is added');
    }

    public function testAFieldWithAnotherTypeIsAConflict(): void
    {
        $definition = (new WishlistItemType())->schema();
        $remote = self::remote([['id' => 'price', 'labels' => ['singular' => 'Price'], 'type' => 'text']], true);

        static::assertStringContainsString('"price"', (string) SchemaProvisioner::conflict($remote, $definition));
    }

    public function testSettingsAreValidated(): void
    {
        ['settings' => $settings, 'errors' => $errors] = CustomObjectSettings::fromArray(['wishlist_item' => ['enabled' => true], 'product_review' => false, 'Bad Key' => true, 'x' => ['enabled' => 'yes']]);
        static::assertTrue($settings->isEnabled('wishlist_item'));
        static::assertFalse($settings->isEnabled('product_review'));
        static::assertFalse($settings->isEnabled('unknown'));
        static::assertCount(2, $errors);
        static::assertSame(['product_review' => ['enabled' => false], 'wishlist_item' => ['enabled' => true]], $settings->toArray());
    }

    public function testDeletesAreChunkedPerConnectionAndSchema(): void
    {
        $ids = array_map(static fn (int $i): string => \sprintf('%032x', $i), range(1, 120));
        $messages = DeleteCustomObjectRecordsMessage::chunked(['c1' => ['s1' => $ids, 's2' => ['a']], 'c2' => ['s1' => ['b', 'b']]]);

        static::assertSame([50, 50, 20, 1, 1], array_map(static fn (DeleteCustomObjectRecordsMessage $m): int => \count($m->externalIds), $messages));
        static::assertSame(['c1:s1', 'c1:s1', 'c1:s1', 'c1:s2', 'c2:s1'], array_map(static fn (DeleteCustomObjectRecordsMessage $m): string => $m->connectionId . ':' . $m->schemaId, $messages));
        static::assertSame(2, $messages[0]->withAttempt(2)->attempt);
    }

    /**
     * @param list<array<string, mixed>> $fields
     */
    private static function remote(array $fields, bool $withContact): CustomObjectSchema
    {
        return CustomObjectSchema::fromArray([
            'id' => 's-1',
            'slug' => 'shopware-wishlist-item',
            'labels' => ['singular' => 'Wishlist item', 'plural' => 'Wishlist items'],
            'fields' => $fields,
            'relationships' => $withContact ? [SchemaDefinition::relationship()] : [],
        ]);
    }
}
