<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Ecom\Product;

use Mvx\ActiveCampaign\Ecom\Product\ProductMutation;
use Mvx\ActiveCampaign\Ecom\Product\ProductPayloadMapper;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\System\Tag\TagCollection;
use Shopware\Core\System\Tag\TagEntity;

/**
 * Every field the catalog can send exists in the ProductInput of the schema fixture with a matching
 * type (transcribed from the ActiveCampaign documentation; a sandbox spike updates the fixture
 * first), and the mutation uses only documented operations and fields.
 */
#[CoversClass(ProductMutation::class)]
#[CoversClass(ProductPayloadMapper::class)]
final class ProductMutationSchemaTest extends TestCase
{
    /** @var array{operations: array{mutation: list<string>}, arguments: array<string, array<string, string>>, types: array<string, array<string, string>>, enums: array<string, list<string>>} */
    private array $schema;

    protected function setUp(): void
    {
        /** @var array{operations: array{mutation: list<string>}, arguments: array<string, array<string, string>>, types: array<string, array<string, string>>, enums: array<string, list<string>>} $schema */
        $schema = ApiTestEnvironment::fixture('ecom_products_schema');
        $this->schema = $schema;
    }

    public function testFullPayloadMatchesProductInput(): void
    {
        $product = CatalogProducts::product('b0000000000000000000000000000001', 'Runner', 10.0, 12.0);
        $product->setCover(CatalogProducts::media('m1', 'https://cdn.example.com/m1.jpg'));
        $product->setManufacturer(CatalogProducts::manufacturer('Acme'));
        $product->setEan('123');
        $product->setCategories(new CategoryCollection([CatalogProducts::category('d1', 'Shoes', '|' . CatalogProducts::NAVIGATION . '|')]));
        $tag = new TagEntity();
        $tag->setId('t1');
        $tag->setName('new');
        $product->setTags(new TagCollection([$tag]));

        $payload = ProductPayloadMapper::map($product, null, CatalogProducts::channel(), 7, []);

        $this->assertMatches('ProductInput', $payload);
        foreach (['storePrimaryId', 'legacyConnectionId', 'variantPriceAmount', 'variantImages', 'stockStatus', 'isDeleted'] as $field) {
            static::assertArrayHasKey($field, $payload);
        }
    }

    public function testHiddenPayloadMatchesProductInput(): void
    {
        $this->assertMatches('ProductInput', ProductMutation::input(ProductMutation::hidden('b0000000000000000000000000000001', 7)));
    }

    public function testMutationNamesOnlyDocumentedOperationsAndFields(): void
    {
        static::assertSame(1, preg_match('/^mutation (\w+)\(\$products: (\[\w+\]!?)\) \{ (\w+)\(products: \$products\) \{ ([\w ]+) \} \}$/', ProductMutation::QUERY, $match));
        static::assertSame(ProductMutation::OPERATION, $match[1]);
        static::assertContains($match[3], $this->schema['operations']['mutation']);
        static::assertSame($this->schema['arguments'][$match[3]]['products'], rtrim($match[2], '!'));
        foreach (explode(' ', $match[4]) as $field) {
            static::assertArrayHasKey($field, $this->schema['types']['Product'], $field);
        }
    }

    /**
     * @param array<string, mixed> $value
     */
    private function assertMatches(string $type, array $value): void
    {
        $fields = $this->schema['types'][$type];
        foreach ($fields as $field => $fieldType) {
            if (str_ends_with($fieldType, '!')) {
                static::assertArrayHasKey($field, $value, $type . '.' . $field . ' is required');
            }
        }
        foreach ($value as $field => $fieldValue) {
            static::assertArrayHasKey($field, $fields, $type . '.' . $field . ' is not in the schema');
            $this->assertType(rtrim($fields[$field], '!'), $fieldValue, $type . '.' . $field);
        }
    }

    private function assertType(string $type, mixed $value, string $path): void
    {
        if ($value === null) {
            return;
        }
        if (str_starts_with($type, '[')) {
            static::assertIsList($value, $path);
            foreach ($value as $item) {
                $this->assertType(trim($type, '[]!'), $item, $path . '[]');
            }

            return;
        }
        if (isset($this->schema['enums'][$type])) {
            static::assertContains($value, $this->schema['enums'][$type], $path);

            return;
        }
        if (isset($this->schema['types'][$type])) {
            static::assertIsArray($value, $path);
            /** @var array<string, mixed> $value */
            $this->assertMatches($type, $value);

            return;
        }
        match ($type) {
            'String', 'ID' => static::assertIsString($value, $path),
            'Int' => static::assertIsInt($value, $path),
            'Boolean' => static::assertIsBool($value, $path),
            'BigDecimal' => static::assertTrue(\is_float($value) || \is_int($value), $path . ' is a decimal number'),
            'DateTime' => static::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', \is_string($value) ? $value : '', $path),
            default => static::fail('Unknown type ' . $type . ' of ' . $path),
        };
    }
}
