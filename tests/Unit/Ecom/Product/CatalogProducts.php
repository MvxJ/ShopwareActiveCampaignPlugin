<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Ecom\Product;

use Mvx\ActiveCampaign\Ecom\Product\CatalogChannel;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\ListPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\PriceCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Media\Aggregate\MediaThumbnail\MediaThumbnailCollection;
use Shopware\Core\Content\Media\Aggregate\MediaThumbnail\MediaThumbnailEntity;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Content\Product\Aggregate\ProductManufacturer\ProductManufacturerEntity;
use Shopware\Core\Content\Product\Aggregate\ProductMedia\ProductMediaCollection;
use Shopware\Core\Content\Product\Aggregate\ProductMedia\ProductMediaEntity;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;

/**
 * Sales channel products for the mapper tests, built in memory.
 */
final class CatalogProducts
{
    public const NAVIGATION = 'a0000000000000000000000000000000';

    public static function channel(): CatalogChannel
    {
        return new CatalogChannel('c0000000000000000000000000000000', 'l0000000000000000000000000000000', 'EUR', 2, self::NAVIGATION, 'https://shop.example.com');
    }

    public static function product(string $id, string $name = 'Runner', float $unitPrice = 49.99, ?float $listPrice = null): SalesChannelProductEntity
    {
        $product = new SalesChannelProductEntity();
        $product->setId($id);
        $product->setProductNumber('SW-' . substr($id, 0, 4));
        $product->setTranslated(['name' => $name, 'description' => '<p>Light <b>shoe</b></p>']);
        $product->setCalculatedPrice(new CalculatedPrice(
            $unitPrice,
            $unitPrice,
            new CalculatedTaxCollection(),
            new TaxRuleCollection(),
            1,
            null,
            $listPrice === null ? null : ListPrice::createFromUnitPrice($unitPrice, $listPrice),
        ));
        $product->setCalculatedPrices(new PriceCollection());
        $product->setStock(5);
        $product->setAvailable(true);
        $product->setIsCloseout(false);
        $product->setVariation([]);
        $product->setCreatedAt(new \DateTimeImmutable('2026-01-02 03:04:05', new \DateTimeZone('UTC')));
        $product->setCategories(new CategoryCollection());
        $product->setMedia(new ProductMediaCollection());

        return $product;
    }

    /**
     * @param array<int, string> $thumbnails width => URL
     */
    public static function media(string $id, string $url, int $position = 0, array $thumbnails = []): ProductMediaEntity
    {
        $media = new MediaEntity();
        $media->setId($id);
        $media->setUrl($url);
        $media->setMetaData(['width' => 1200, 'height' => 800]);
        $collection = new MediaThumbnailCollection();
        foreach ($thumbnails as $width => $thumbnailUrl) {
            $thumbnail = new MediaThumbnailEntity();
            $thumbnail->setId($id . $width);
            $thumbnail->setWidth($width);
            $thumbnail->setHeight(intdiv($width * 2, 3));
            $thumbnail->setUrl($thumbnailUrl);
            $collection->add($thumbnail);
        }
        $media->setThumbnails($collection);

        $productMedia = new ProductMediaEntity();
        $productMedia->setId('pm' . $id);
        $productMedia->setMediaId($id);
        $productMedia->setPosition($position);
        $productMedia->setMedia($media);

        return $productMedia;
    }

    public static function category(string $id, string $name, ?string $path): CategoryEntity
    {
        $category = new CategoryEntity();
        $category->setId($id);
        $category->setTranslated(['name' => $name]);
        $category->setPath($path);

        return $category;
    }

    public static function manufacturer(string $name): ProductManufacturerEntity
    {
        $manufacturer = new ProductManufacturerEntity();
        $manufacturer->setId('m1');
        $manufacturer->setTranslated(['name' => $name]);

        return $manufacturer;
    }
}
