<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Content\Product\Aggregate\ProductMedia\ProductMediaEntity;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;

/**
 * Maps a sales channel product (calculated price, inheritance and translation as the storefront
 * shows them) to a ProductInput of the Ecommerce GraphQL API. Pure: everything comes in.
 *
 *  - storePrimaryId = product id of the buyable product (variant), the external id of order products
 *    (11); storeBaseProductId = parent id (own id for a simple product); baseProduct* = parent data;
 *  - price: unit price for quantity 1 of the channel's default customer group (gross or net as the
 *    group displays it) as a decimal in the channel currency; isOnSale when a higher list price exists;
 *  - images: the cover (a thumbnail at least 600 px wide when there is one) and up to 10 media of the
 *    base product; URLs: the canonical SEO URL on the channel domain (ProductUrlResolver);
 *  - categories: the product's categories inside the channel navigation, main category first (max 20);
 *  - stockStatus: IN_STOCK when available with stock, BACKORDER when it may be sold without stock
 *    (no closeout), else OUT_OF_STOCK.
 *
 * Null values are sent on purpose: the mutation patches, so a removed value must be cleared.
 */
final class ProductPayloadMapper
{
    public const MAX_DESCRIPTION = 2000;

    public const MAX_IMAGES = 10;

    public const MAX_CATEGORIES = 20;

    public const THUMBNAIL_MIN_WIDTH = 600;

    /**
     * @param array<string, string> $paths SEO paths by product id (ProductUrlResolver::paths())
     *
     * @return array<string, mixed>
     */
    public static function map(
        SalesChannelProductEntity $product,
        ?SalesChannelProductEntity $parent,
        CatalogChannel $channel,
        int $legacyConnectionId,
        array $paths,
    ): array {
        $base = $parent ?? $product;
        $price = $product->getCalculatedPrices()->first() ?? $product->getCalculatedPrice();
        $unitPrice = round($price->getUnitPrice(), $channel->currencyDecimals);
        $listPrice = $price->getListPrice()?->getPrice();
        $available = $product->getAvailable() && $product->getStock() > 0;
        $backorder = !$available && !$product->getIsCloseout();
        $name = self::text($product, 'name') ?? $product->getProductNumber();
        $options = array_values(array_filter(array_map(
            static fn (array $variation): string => \is_string($variation['option'] ?? null) ? $variation['option'] : '',
            $product->getVariation(),
        )));
        $path = $paths[$product->getId()] ?? ProductUrlResolver::FALLBACK_PATH . $product->getId();
        $basePath = $paths[$base->getId()] ?? $path;
        $cover = self::image($product->getCover() ?? $base->getCover());

        return [
            'storePrimaryId' => $product->getId(),
            'legacyConnectionId' => $legacyConnectionId,
            'storeBaseProductId' => $base->getId(),
            'baseProductName' => self::text($base, 'name') ?? $name,
            'baseProductDescription' => self::description(self::text($base, 'description')),
            'baseProductUrl' => self::url($channel, $basePath),
            'baseProductUrlSlug' => $basePath,
            'baseProductImages' => self::images($base),
            'baseProductStoreCreatedDate' => self::date($base->getCreatedAt()),
            'baseProductStoreModifiedDate' => self::date($base->getUpdatedAt() ?? $base->getCreatedAt()),
            'variantSku' => $product->getProductNumber(),
            'variantName' => $options === [] ? $name : $name . ' – ' . implode(' / ', $options),
            'variantDescription' => self::description(self::text($product, 'description')),
            'variantUrl' => self::url($channel, $path),
            'variantUrlSlug' => $path,
            'variantPriceAmount' => $unitPrice,
            'variantPriceCurrency' => $channel->currencyIsoCode,
            'variantImages' => $cover === null ? [] : [$cover],
            'variantStoreCreatedDate' => self::date($product->getCreatedAt()),
            'variantStoreModifiedDate' => self::date($product->getUpdatedAt() ?? $product->getCreatedAt()),
            'categories' => self::categories($product, $channel),
            'tags' => self::tags($product),
            'brand' => $product->getManufacturer() === null ? null : self::text($product->getManufacturer(), 'name'),
            'upc' => self::nonEmpty($product->getEan()),
            'stockStatus' => match (true) {
                $available => 'IN_STOCK',
                $backorder => 'BACKORDER',
                default => 'OUT_OF_STOCK',
            },
            'isBackordersAllowed' => !$product->getIsCloseout(),
            'isOnSale' => $listPrice !== null && round($listPrice, $channel->currencyDecimals) > $unitPrice,
            'isVirtual' => self::isVirtual($product),
            'isDeleted' => false,
            'isVisible' => true,
        ];
    }

    /**
     * Plain text: HTML removed, whitespace collapsed, at most MAX_DESCRIPTION characters.
     * @todo sandbox: length limit of the description fields
     */
    public static function description(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }
        $text = html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>', '</div>'], [' <br', ' </p>', ' </li>', ' </div>'], $html)), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return null;
        }

        return mb_strlen($text) > self::MAX_DESCRIPTION ? rtrim(mb_substr($text, 0, self::MAX_DESCRIPTION - 1)) . '…' : $text;
    }

    /**
     * @return array{url: string, width?: int, height?: int}|null
     */
    public static function image(?ProductMediaEntity $productMedia, bool $thumbnail = true): ?array
    {
        $media = $productMedia?->getMedia();
        if ($media === null || $media->getUrl() === '') {
            return null;
        }

        if ($thumbnail) {
            $best = null;
            foreach ($media->getThumbnails() ?? [] as $candidate) {
                if ($candidate->getUrl() !== '' && $candidate->getWidth() >= self::THUMBNAIL_MIN_WIDTH
                    && ($best === null || $candidate->getWidth() < $best->getWidth())) {
                    $best = $candidate;
                }
            }
            if ($best !== null) {
                return ['url' => $best->getUrl(), 'width' => $best->getWidth(), 'height' => $best->getHeight()];
            }
        }

        return ['url' => $media->getUrl()] + self::dimensions($media);
    }

    /**
     * @return list<array{url: string, width?: int, height?: int}>
     */
    private static function images(SalesChannelProductEntity $product): array
    {
        $media = $product->getMedia()?->getElements() ?? [];
        usort($media, static fn (ProductMediaEntity $a, ProductMediaEntity $b): int => [$a->getPosition(), $a->getId()] <=> [$b->getPosition(), $b->getId()]);
        $images = [];
        foreach ($media as $productMedia) {
            $image = self::image($productMedia, false);
            if ($image !== null) {
                $images[] = $image;
            }
            if (\count($images) === self::MAX_IMAGES) {
                break;
            }
        }
        if ($images === []) {
            $cover = self::image($product->getCover(), false);

            return $cover === null ? [] : [$cover];
        }

        return $images;
    }

    /**
     * @return array{width?: int, height?: int}
     */
    private static function dimensions(MediaEntity $media): array
    {
        $meta = $media->getMetaData() ?? [];
        $width = $meta['width'] ?? null;
        $height = $meta['height'] ?? null;

        return \is_int($width) && \is_int($height) ? ['width' => $width, 'height' => $height] : [];
    }

    /**
     * @return list<string>
     */
    private static function categories(SalesChannelProductEntity $product, CatalogChannel $channel): array
    {
        $main = null;
        foreach ($product->getMainCategories() ?? [] as $mainCategory) {
            if ($mainCategory->getSalesChannelId() === $channel->salesChannelId) {
                $main = $mainCategory->getCategoryId();
            }
        }

        $categories = array_values(array_filter(
            $product->getCategories()?->getElements() ?? [],
            static fn (CategoryEntity $category): bool => $channel->navigationCategoryId === null
                || $category->getId() === $channel->navigationCategoryId
                || str_contains($category->getPath() ?? '', '|' . $channel->navigationCategoryId . '|'),
        ));
        usort($categories, static fn (CategoryEntity $a, CategoryEntity $b): int => [$a->getId() !== $main, self::text($a, 'name') ?? '', $a->getId()]
            <=> [$b->getId() !== $main, self::text($b, 'name') ?? '', $b->getId()]);

        $names = [];
        foreach ($categories as $category) {
            $name = self::text($category, 'name');
            if ($name !== null && !\in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return \array_slice($names, 0, self::MAX_CATEGORIES);
    }

    /**
     * @return list<string>
     */
    private static function tags(SalesChannelProductEntity $product): array
    {
        $tags = [];
        foreach ($product->getTags() ?? [] as $tag) {
            $tags[] = $tag->getName();
        }
        $tags = array_values(array_unique($tags));
        sort($tags);

        return $tags;
    }

    /**
     * Digital product: `type` in Shopware 6.7, the `is-download` state in 6.6.
     */
    private static function isVirtual(SalesChannelProductEntity $product): bool
    {
        $type = $product->has('type') ? $product->get('type') : null;
        if (\is_string($type)) {
            return $type === 'digital';
        }
        $states = $product->has('states') ? $product->get('states') : [];

        return \is_array($states) && \in_array('is-download', $states, true);
    }

    private static function text(Entity $entity, string $field): ?string
    {
        $value = $entity->getTranslation($field) ?? ($entity->has($field) ? $entity->get($field) : null);

        return \is_string($value) ? self::nonEmpty($value) : null;
    }

    private static function nonEmpty(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }

    private static function url(CatalogChannel $channel, string $path): ?string
    {
        return $channel->baseUrl === null ? null : ProductUrlResolver::url($channel->baseUrl, $path);
    }

    private static function date(?\DateTimeInterface $date): ?string
    {
        return $date === null ? null : \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
