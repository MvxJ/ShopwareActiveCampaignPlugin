<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Ecom\Product;

use Mvx\ActiveCampaign\Ecom\Product\ProductPayloadMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\PriceCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Content\Product\Aggregate\ProductMedia\ProductMediaCollection;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryCollection;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryEntity;
use Shopware\Core\System\Tag\TagCollection;
use Shopware\Core\System\Tag\TagEntity;

#[CoversClass(ProductPayloadMapper::class)]
final class ProductPayloadMapperTest extends TestCase
{
    private const ID = 'b0000000000000000000000000000001';

    public function testSimpleProduct(): void
    {
        $product = CatalogProducts::product(self::ID, 'Runner', 49.994);
        $product->setEan('4006381333931');
        $product->setManufacturer(CatalogProducts::manufacturer('Acme'));
        $product->setCover(CatalogProducts::media('m1', 'https://cdn.example.com/m1.jpg', 0, [400 => 'https://cdn.example.com/m1_400.jpg', 800 => 'https://cdn.example.com/m1_800.jpg', 1920 => 'https://cdn.example.com/m1_1920.jpg']));
        $product->setMedia(new ProductMediaCollection([
            CatalogProducts::media('m2', 'https://cdn.example.com/m2.jpg', 2),
            CatalogProducts::media('m1', 'https://cdn.example.com/m1.jpg', 1),
        ]));
        $tag = new TagEntity();
        $tag->setId('t1');
        $tag->setName('summer');
        $product->setTags(new TagCollection([$tag]));
        $product->setUpdatedAt(new \DateTimeImmutable('2026-03-04 05:06:07', new \DateTimeZone('Europe/Berlin')));

        $payload = ProductPayloadMapper::map($product, null, CatalogProducts::channel(), 7, [self::ID => 'shoes/runner']);

        static::assertSame([
            'storePrimaryId' => self::ID,
            'legacyConnectionId' => 7,
            'storeBaseProductId' => self::ID,
            'baseProductName' => 'Runner',
            'baseProductDescription' => 'Light shoe',
            'baseProductUrl' => 'https://shop.example.com/shoes/runner',
            'baseProductUrlSlug' => 'shoes/runner',
            'baseProductImages' => [
                ['url' => 'https://cdn.example.com/m1.jpg', 'width' => 1200, 'height' => 800],
                ['url' => 'https://cdn.example.com/m2.jpg', 'width' => 1200, 'height' => 800],
            ],
            'baseProductStoreCreatedDate' => '2026-01-02T03:04:05Z',
            'baseProductStoreModifiedDate' => '2026-03-04T04:06:07Z',
            'variantSku' => 'SW-b000',
            'variantName' => 'Runner',
            'variantDescription' => 'Light shoe',
            'variantUrl' => 'https://shop.example.com/shoes/runner',
            'variantUrlSlug' => 'shoes/runner',
            'variantPriceAmount' => 49.99,
            'variantPriceCurrency' => 'EUR',
            'variantImages' => [['url' => 'https://cdn.example.com/m1_800.jpg', 'width' => 800, 'height' => 533]],
            'variantStoreCreatedDate' => '2026-01-02T03:04:05Z',
            'variantStoreModifiedDate' => '2026-03-04T04:06:07Z',
            'categories' => [],
            'tags' => ['summer'],
            'brand' => 'Acme',
            'upc' => '4006381333931',
            'stockStatus' => 'IN_STOCK',
            'isBackordersAllowed' => true,
            'isOnSale' => false,
            'isVirtual' => false,
            'isDeleted' => false,
            'isVisible' => true,
        ], $payload);
    }

    public function testVariantUsesParentAsBaseProductAndOptionNames(): void
    {
        $parent = CatalogProducts::product('b0000000000000000000000000000002', 'Shirt');
        $parent->setMedia(new ProductMediaCollection([CatalogProducts::media('m3', 'https://cdn.example.com/m3.jpg')]));
        $variant = CatalogProducts::product(self::ID, 'Shirt');
        $variant->setParentId($parent->getId());
        $variant->setVariation([['group' => 'Colour', 'option' => 'Red'], ['group' => 'Size', 'option' => 'L']]);

        $payload = ProductPayloadMapper::map($variant, $parent, CatalogProducts::channel(), 7, [$parent->getId() => 'shirt']);

        static::assertSame($parent->getId(), $payload['storeBaseProductId']);
        static::assertSame('Shirt – Red / L', $payload['variantName']);
        static::assertSame('Shirt', $payload['baseProductName']);
        static::assertSame('https://shop.example.com/shirt', $payload['baseProductUrl']);
        static::assertSame('https://shop.example.com/detail/' . self::ID, $payload['variantUrl'], 'no SEO URL: the detail route');
        static::assertSame([['url' => 'https://cdn.example.com/m3.jpg', 'width' => 1200, 'height' => 800]], $payload['baseProductImages']);
        static::assertSame([], $payload['variantImages'], 'no cover');
    }

    public function testNetPriceAndListPriceMakeTheProductOnSale(): void
    {
        $product = CatalogProducts::product(self::ID, 'Runner', 42.0, 60.0);
        static::assertSame(42.0, ProductPayloadMapper::map($product, null, CatalogProducts::channel(), 7, [])['variantPriceAmount'], 'the calculated unit price of the context (gross or net)');
        static::assertTrue(ProductPayloadMapper::map($product, null, CatalogProducts::channel(), 7, [])['isOnSale']);

        $tiered = CatalogProducts::product(self::ID, 'Runner', 42.0);
        $tiered->setCalculatedPrices(new PriceCollection([new CalculatedPrice(39.5, 39.5, new CalculatedTaxCollection(), new TaxRuleCollection())]));
        static::assertSame(39.5, ProductPayloadMapper::map($tiered, null, CatalogProducts::channel(), 7, [])['variantPriceAmount'], 'first advanced price');
    }

    public function testStockStatus(): void
    {
        $product = CatalogProducts::product(self::ID);
        $product->setStock(0);
        $product->setAvailable(true);
        static::assertSame(['BACKORDER', true], self::stock($product), 'sellable without stock');

        $product->setIsCloseout(true);
        $product->setAvailable(false);
        static::assertSame(['OUT_OF_STOCK', false], self::stock($product), 'closeout without stock');

        $product->setStock(3);
        $product->setAvailable(true);
        static::assertSame(['IN_STOCK', false], self::stock($product));

        // Shopware 6.7: type, 6.6: states
        $product->assign($product->has('type') ? ['type' => 'digital'] : ['states' => ['is-download']]);
        static::assertTrue(ProductPayloadMapper::map($product, null, CatalogProducts::channel(), 7, [])['isVirtual']);
    }

    public function testCategoriesOfTheNavigationOnlyMainCategoryFirst(): void
    {
        $nav = CatalogProducts::NAVIGATION;
        $product = CatalogProducts::product(self::ID);
        $product->setCategories(new CategoryCollection([
            CatalogProducts::category('d1', 'Accessories', '|' . $nav . '|'),
            CatalogProducts::category('d2', 'Shoes', '|' . $nav . '|'),
            CatalogProducts::category('d3', 'Footer', '|f0000000000000000000000000000000|'),
        ]));
        $main = new MainCategoryEntity();
        $main->setId('mc1');
        $main->setCategoryId('d2');
        $main->setSalesChannelId(CatalogProducts::channel()->salesChannelId);
        $product->setMainCategories(new MainCategoryCollection([$main]));

        static::assertSame(['Shoes', 'Accessories'], ProductPayloadMapper::map($product, null, CatalogProducts::channel(), 7, [])['categories']);
    }

    public function testDescriptionIsPlainTextAndTruncated(): void
    {
        static::assertSame('Line one Line two & more', ProductPayloadMapper::description("<p>Line one</p>\n<p>Line   two &amp; more</p>"));
        static::assertNull(ProductPayloadMapper::description('<p> </p>'));
        $long = ProductPayloadMapper::description(str_repeat('a', 3000));
        static::assertSame(ProductPayloadMapper::MAX_DESCRIPTION, mb_strlen((string) $long));
    }

    public function testNoDomainSendsNoUrl(): void
    {
        $channel = CatalogProducts::channel();
        $headless = new \Mvx\ActiveCampaign\Ecom\Product\CatalogChannel($channel->salesChannelId, $channel->languageId, 'PLN', 2, null, null);
        $payload = ProductPayloadMapper::map(CatalogProducts::product(self::ID), null, $headless, 7, []);
        static::assertNull($payload['variantUrl']);
        static::assertSame('PLN', $payload['variantPriceCurrency']);
    }

    /**
     * @return array{mixed, mixed}
     */
    private static function stock(\Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity $product): array
    {
        $payload = ProductPayloadMapper::map($product, null, CatalogProducts::channel(), 7, []);

        return [$payload['stockStatus'], $payload['isBackordersAllowed']];
    }
}
