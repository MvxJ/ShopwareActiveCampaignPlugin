<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Wishlist;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\CustomObject\Payload\AbstractCustomObjectPayloadBuilder;
use Mvx\ActiveCampaign\CustomObject\Schema\SchemaStateStore;
use Mvx\ActiveCampaign\CustomObject\Settings\CustomObjectSettingsProvider;
use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeRegistry;
use Mvx\ActiveCampaign\Ecom\Product\ProductUrlResolver;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Ecom\Url\StorefrontUrlResolver;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Wishlist item record: product (id, number, name in the customer's language, variants inherit from
 * their parent, storefront URL), gross price and ISO code of the default currency, the time it was
 * added and the name of the wishlist's sales channel.
 *
 * Queries per batch: items 1, storefront domains 1, SEO URLs 1 per channel and language.
 */
final readonly class WishlistItemPayloadBuilder extends AbstractCustomObjectPayloadBuilder
{
    public function __construct(
        private Connection $connection,
        private StorefrontUrlResolver $domains,
        private ProductUrlResolver $urls,
        CustomObjectSettingsProvider $settings,
        SchemaStateStore $schemas,
        CustomObjectTypeRegistry $types,
    ) {
        parent::__construct($settings, $schemas, $types);
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::WishlistProduct;
    }

    protected function rows(array $entityIds): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(wp.`id`)) AS `id`, LOWER(HEX(wp.`product_id`)) AS `product_id`, wp.`created_at`,
                LOWER(HEX(w.`sales_channel_id`)) AS `channel`, LOWER(HEX(c.`id`)) AS `customer_id`, LOWER(c.`email`) AS `email`,
                LOWER(HEX(c.`language_id`)) AS `language_id`, p.`product_number`,
                COALESCE(pt.`name`, ptd.`name`, ppt.`name`, pptd.`name`) AS `name`,
                JSON_UNQUOTE(JSON_EXTRACT(COALESCE(p.`price`, pp.`price`), :priceGross)) AS `price`,
                cur.`iso_code` AS `currency`, COALESCE(sct.`name`, sctd.`name`) AS `channel_name`
             FROM `customer_wishlist_product` wp
             JOIN `customer_wishlist` w ON w.`id` = wp.`customer_wishlist_id`
             LEFT JOIN `customer` c ON c.`id` = w.`customer_id`
             LEFT JOIN `product` p ON p.`id` = wp.`product_id` AND p.`version_id` = wp.`product_version_id`
             LEFT JOIN `product` pp ON pp.`id` = p.`parent_id` AND pp.`version_id` = p.`version_id`
             LEFT JOIN `product_translation` pt ON pt.`product_id` = p.`id` AND pt.`product_version_id` = p.`version_id` AND pt.`language_id` = c.`language_id`
             LEFT JOIN `product_translation` ptd ON ptd.`product_id` = p.`id` AND ptd.`product_version_id` = p.`version_id` AND ptd.`language_id` = :defaultLanguage
             LEFT JOIN `product_translation` ppt ON ppt.`product_id` = p.`parent_id` AND ppt.`product_version_id` = p.`version_id` AND ppt.`language_id` = c.`language_id`
             LEFT JOIN `product_translation` pptd ON pptd.`product_id` = p.`parent_id` AND pptd.`product_version_id` = p.`version_id` AND pptd.`language_id` = :defaultLanguage
             LEFT JOIN `currency` cur ON cur.`id` = :defaultCurrency
             LEFT JOIN `sales_channel_translation` sct ON sct.`sales_channel_id` = w.`sales_channel_id` AND sct.`language_id` = c.`language_id`
             LEFT JOIN `sales_channel_translation` sctd ON sctd.`sales_channel_id` = w.`sales_channel_id` AND sctd.`language_id` = :defaultLanguage
             WHERE wp.`id` IN (:ids)',
            [
                'ids' => Uuid::fromHexToBytesList($entityIds),
                'priceGross' => '$.c' . Defaults::CURRENCY . '.gross',
                'defaultLanguage' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
                'defaultCurrency' => Uuid::fromHexToBytes(Defaults::CURRENCY),
            ],
            ['ids' => ArrayParameterType::BINARY],
        );
        $result = [];
        foreach ($rows as $row) {
            $result[RowValue::string($row['id'])] = $row;
        }

        return $result;
    }

    protected function fields(array $rows): array
    {
        $byLocale = [];
        foreach ($rows as $row) {
            $byLocale[RowValue::string($row['channel']) . ':' . RowValue::string($row['language_id'])][] = RowValue::string($row['product_id']);
        }
        $domains = $this->domains->load(array_values(array_unique(array_map(static fn (array $row): string => RowValue::string($row['channel']), $rows))));
        $paths = [];
        foreach ($byLocale as $locale => $productIds) {
            [$channel, $language] = explode(':', $locale, 2);
            $paths[$locale] = $language === '' ? [] : $this->urls->paths($productIds, $channel, $language);
        }

        $fields = [];
        foreach ($rows as $id => $row) {
            $channel = RowValue::string($row['channel']);
            $language = RowValue::string($row['language_id']);
            $productId = RowValue::string($row['product_id']);
            $domain = $language === '' ? null : $domains->match($channel, $language);
            $path = $paths[$channel . ':' . $language][$productId] ?? null;
            $price = $row['price'] ?? null;
            $fields[$id] = [
                'product-id' => $productId,
                'product-number' => RowValue::nullableString($row['product_number']),
                'product-name' => RowValue::nullableString($row['name']),
                'product-url' => $domain === null || $path === null ? null : ProductUrlResolver::url($domain['url'], $path),
                'price' => is_numeric($price) ? round((float) $price, 2) : null,
                'currency' => is_numeric($price) ? RowValue::nullableString($row['currency']) : null,
                'added-at' => self::isoDate($row['created_at']),
                'sales-channel' => RowValue::nullableString($row['channel_name']),
            ];
        }

        return $fields;
    }
}
