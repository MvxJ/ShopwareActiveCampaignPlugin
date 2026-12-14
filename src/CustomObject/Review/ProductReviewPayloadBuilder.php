<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Review;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\CustomObject\Payload\AbstractCustomObjectPayloadBuilder;
use Mvx\ActiveCampaign\CustomObject\Schema\SchemaStateStore;
use Mvx\ActiveCampaign\CustomObject\Settings\CustomObjectSettingsProvider;
use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeRegistry;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Product review record of a registered customer: product (id, number, name in the review's
 * language), title, content (at most 5000 characters), rating, approval (`yes`/`no`), creation time
 * and locale. Reviews without a customer (guests, imported external reviews) are skipped, so no
 * contacts are created for them. One query per batch.
 */
final readonly class ProductReviewPayloadBuilder extends AbstractCustomObjectPayloadBuilder
{
    private const MAX_CONTENT = 5000;

    public function __construct(
        private Connection $connection,
        CustomObjectSettingsProvider $settings,
        SchemaStateStore $schemas,
        CustomObjectTypeRegistry $types,
    ) {
        parent::__construct($settings, $schemas, $types);
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::ProductReview;
    }

    protected function rows(array $entityIds): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(r.`id`)) AS `id`, LOWER(HEX(r.`product_id`)) AS `product_id`, LOWER(HEX(r.`sales_channel_id`)) AS `channel`,
                LOWER(HEX(c.`id`)) AS `customer_id`, LOWER(c.`email`) AS `email`, r.`title`, r.`content`, r.`points`, r.`status`, r.`created_at`,
                p.`product_number`, COALESCE(pt.`name`, ptd.`name`, ppt.`name`, pptd.`name`) AS `name`, lo.`code` AS `locale`
             FROM `product_review` r
             LEFT JOIN `customer` c ON c.`id` = r.`customer_id`
             LEFT JOIN `product` p ON p.`id` = r.`product_id` AND p.`version_id` = r.`product_version_id`
             LEFT JOIN `product_translation` pt ON pt.`product_id` = p.`id` AND pt.`product_version_id` = p.`version_id` AND pt.`language_id` = r.`language_id`
             LEFT JOIN `product_translation` ptd ON ptd.`product_id` = p.`id` AND ptd.`product_version_id` = p.`version_id` AND ptd.`language_id` = :defaultLanguage
             LEFT JOIN `product_translation` ppt ON ppt.`product_id` = p.`parent_id` AND ppt.`product_version_id` = p.`version_id` AND ppt.`language_id` = r.`language_id`
             LEFT JOIN `product_translation` pptd ON pptd.`product_id` = p.`parent_id` AND pptd.`product_version_id` = p.`version_id` AND pptd.`language_id` = :defaultLanguage
             LEFT JOIN `language` l ON l.`id` = r.`language_id`
             LEFT JOIN `locale` lo ON lo.`id` = l.`locale_id`
             WHERE r.`id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($entityIds), 'defaultLanguage' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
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
        $fields = [];
        foreach ($rows as $id => $row) {
            $content = RowValue::nullableString($row['content']);
            $fields[$id] = [
                'product-id' => RowValue::string($row['product_id']),
                'product-number' => RowValue::nullableString($row['product_number']),
                'product-name' => RowValue::nullableString($row['name']),
                'title' => RowValue::nullableString($row['title']),
                'content' => $content === null ? null : mb_substr(trim($content), 0, self::MAX_CONTENT),
                'rating' => is_numeric($row['points']) ? round((float) $row['points'], 1) : null,
                'approved' => (bool) $row['status'] ? 'yes' : 'no',
                'created-at' => self::isoDate($row['created_at']),
                'language' => RowValue::nullableString($row['locale']),
            ];
        }

        return $fields;
    }
}
