<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Storefront URLs of products in one sales channel and language: the canonical SEO URL of the
 * product detail page on the given domain, else `/detail/{id}`. Shared by the order lines (11) and
 * the product catalog (12), so both send the same URL. One query per call.
 */
final readonly class ProductUrlResolver
{
    public const FALLBACK_PATH = 'detail/';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param list<string> $productIds hex ids
     *
     * @return array<string, string> path without leading slash by product id (every given id)
     */
    public function paths(array $productIds, string $salesChannelId, string $languageId): array
    {
        $productIds = array_values(array_unique($productIds));
        if ($productIds === []) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`foreign_key`)) AS `id`, `seo_path_info` FROM `seo_url`
             WHERE `foreign_key` IN (:ids) AND `route_name` = \'frontend.detail.page\' AND `sales_channel_id` = :channel
               AND `language_id` = :language AND `is_canonical` = 1 AND `is_deleted` = 0',
            [
                'ids' => Uuid::fromHexToBytesList($productIds),
                'channel' => Uuid::fromHexToBytes($salesChannelId),
                'language' => Uuid::fromHexToBytes($languageId),
            ],
            ['ids' => ArrayParameterType::BINARY],
        );
        $seo = [];
        foreach ($rows as $row) {
            $seo[RowValue::string($row['id'])] = ltrim(RowValue::string($row['seo_path_info']), '/');
        }

        $paths = [];
        foreach ($productIds as $productId) {
            $paths[$productId] = $seo[$productId] ?? self::FALLBACK_PATH . $productId;
        }

        return $paths;
    }

    public static function url(string $baseUrl, string $path): string
    {
        return rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
    }
}
