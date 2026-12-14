<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Shopware\Core\Content\Media\Core\Application\AbstractMediaUrlGenerator;
use Shopware\Core\Content\Media\Core\Params\UrlParams;
use Shopware\Core\Content\Media\Core\Params\UrlParamsSource;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Category, image and product URL of the products of order and cart lines, for one sales channel,
 * language and storefront domain (batched: three queries per call). Product ids are the ids of the
 * variants: this is the external id of e-commerce order products and of the catalog (12).
 *
 *  - category: the product's main category in the channel, else its first category (inherited
 *    from the parent), named in the language (fallback: system language);
 *  - image: the cover (inherited), absolute URL of the media URL generator;
 *  - URL: canonical SEO URL of the channel and language on the domain, else `/detail/{id}`.
 */
final readonly class ProductLineEnricher
{
    public function __construct(
        private Connection $connection,
        private AbstractMediaUrlGenerator $mediaUrls,
    ) {
    }

    /**
     * @param list<string> $productIds hex ids
     *
     * @return array<string, ProductLine> by product id; products that no longer exist are missing
     */
    public function enrich(array $productIds, string $salesChannelId, string $languageId, ?string $baseUrl): array
    {
        $productIds = array_values(array_unique($productIds));
        if ($productIds === []) {
            return [];
        }
        $ids = array_values(Uuid::fromHexToBytesList($productIds));
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $channel = Uuid::fromHexToBytes($salesChannelId);

        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS `id`, COALESCE(p.`product_number`, parent.`product_number`) AS `number`,
                COALESCE(p.`category_ids`, parent.`category_ids`) AS `categories`,
                (SELECT LOWER(HEX(mc.`category_id`)) FROM `main_category` mc
                    WHERE mc.`product_id` IN (p.`id`, COALESCE(p.`parent_id`, p.`id`)) AND mc.`product_version_id` = p.`version_id`
                        AND mc.`sales_channel_id` = :channel
                    ORDER BY mc.`product_id` = p.`id` DESC LIMIT 1) AS `main_category`,
                LOWER(HEX(m.`id`)) AS `media_id`, m.`path`, m.`updated_at`, m.`created_at`
             FROM `product` p
             LEFT JOIN `product` parent ON parent.`id` = p.`parent_id` AND parent.`version_id` = p.`version_id`
             LEFT JOIN `product_media` pm ON pm.`id` = COALESCE(p.`product_media_id`, parent.`product_media_id`) AND pm.`version_id` = p.`version_id`
             LEFT JOIN `media` m ON m.`id` = pm.`media_id`
             WHERE p.`id` IN (:ids) AND p.`version_id` = :live',
            ['ids' => $ids, 'live' => $live, 'channel' => $channel],
            ['ids' => ArrayParameterType::BINARY],
        );

        $categoryOf = $media = [];
        foreach ($rows as $row) {
            $id = RowValue::string($row['id']);
            $category = \is_string($row['main_category']) ? $row['main_category'] : null;
            if ($category === null && \is_string($row['categories'])) {
                $list = json_decode($row['categories'], true);
                $category = \is_array($list) && \is_string($list[0] ?? null) ? strtolower($list[0]) : null;
            }
            $categoryOf[$id] = $category;
            if (\is_string($row['media_id']) && \is_string($row['path']) && $row['path'] !== '') {
                $date = \is_string($row['updated_at'] ?? null) ? $row['updated_at'] : (\is_string($row['created_at']) ? $row['created_at'] : null);
                $media[$id] = new UrlParams($row['media_id'], UrlParamsSource::MEDIA, $row['path'], $date === null ? null : new \DateTimeImmutable($date));
            }
        }

        $names = $this->categoryNames(array_values(array_filter($categoryOf, 'is_string')), $languageId);
        $images = $media === [] ? [] : $this->mediaUrls->generate($media);
        $seo = $baseUrl === null ? [] : $this->seoPaths($ids, $channel, $languageId);

        $lines = [];
        foreach ($rows as $row) {
            $id = RowValue::string($row['id']);
            $url = null;
            if ($baseUrl !== null) {
                $url = $baseUrl . '/' . ltrim($seo[$id] ?? 'detail/' . $id, '/');
            }
            $lines[$id] = new ProductLine(
                isset($categoryOf[$id]) ? ($names[$categoryOf[$id]] ?? null) : null,
                $images[$id] ?? null,
                $url,
                \is_string($row['number']) ? $row['number'] : null,
            );
        }

        return $lines;
    }

    /**
     * @param list<string> $categoryIds
     *
     * @return array<string, string>
     */
    private function categoryNames(array $categoryIds, string $languageId): array
    {
        if ($categoryIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`category_id`)) AS `id`, `language_id` = :language AS `own`, `name` FROM `category_translation`
             WHERE `category_id` IN (:ids) AND `category_version_id` = :live AND `language_id` IN (:language, :system) AND `name` IS NOT NULL',
            [
                'ids' => Uuid::fromHexToBytesList(array_values(array_unique($categoryIds))),
                'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'language' => Uuid::fromHexToBytes($languageId),
                'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
            ],
            ['ids' => ArrayParameterType::BINARY],
        );
        $names = [];
        foreach ($rows as $row) {
            if ((bool) $row['own'] || !isset($names[RowValue::string($row['id'])])) {
                $names[RowValue::string($row['id'])] = RowValue::string($row['name']);
            }
        }

        return $names;
    }

    /**
     * @param list<string> $ids binary product ids
     *
     * @return array<string, string> SEO path by product id
     */
    private function seoPaths(array $ids, string $channel, string $languageId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`foreign_key`)) AS `id`, `seo_path_info` FROM `seo_url`
             WHERE `foreign_key` IN (:ids) AND `route_name` = \'frontend.detail.page\' AND `sales_channel_id` = :channel
               AND `language_id` = :language AND `is_canonical` = 1 AND `is_deleted` = 0',
            ['ids' => $ids, 'channel' => $channel, 'language' => Uuid::fromHexToBytes($languageId)],
            ['ids' => ArrayParameterType::BINARY],
        );
        $paths = [];
        foreach ($rows as $row) {
            $paths[RowValue::string($row['id'])] = RowValue::string($row['seo_path_info']);
        }

        return $paths;
    }
}
