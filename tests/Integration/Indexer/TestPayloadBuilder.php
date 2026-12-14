<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Indexer;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Contact\Builder\CustomerContactBuilder;
use Mvx\ActiveCampaign\Contact\Builder\NewsletterRecipientContactBuilder;
use Mvx\ActiveCampaign\Ecom\Customer\EcomCustomerBuilder;
use Mvx\ActiveCampaign\Ecom\Order\EcomOrderBuilder;
use Mvx\ActiveCampaign\Ecom\Product\ProductPayloadBuilder;
use Mvx\ActiveCampaign\Sync\Aggregate\CustomerAggregateLoader;
use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\Payload\PayloadDraft;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Test-only payload builders (registered in services_test.php) that stand in for the builders of
 * the indexer tests: a few mapped fields read with plain SQL, batched. Disabled by default, so the
 * indexers stay no-ops in other tests. They decorate the production builders and delegate to them
 * while disabled.
 */
final class TestPayloadBuilder implements PayloadBuilderInterface
{
    /** @var array<string, array{string, string}> service suffix => [entity, remote type] */
    public const DEFINITIONS = [
        'customer_contact' => ['customer', 'contact'],
        'customer_ecom_customer' => ['customer', 'ecom_customer'],
        'newsletter_contact' => ['newsletter_recipient', 'contact'],
        'order_ecom_order' => ['order', 'ecom_order'],
        'product_product' => ['product', 'product'],
    ];

    /** @var array<string, class-string<PayloadBuilderInterface>> service suffix => decorated production builder */
    public const PRODUCTION_BUILDERS = [
        'customer_contact' => CustomerContactBuilder::class,
        'newsletter_contact' => NewsletterRecipientContactBuilder::class,
        'customer_ecom_customer' => EcomCustomerBuilder::class,
        'order_ecom_order' => EcomOrderBuilder::class,
        'product_product' => ProductPayloadBuilder::class,
    ];

    public static bool $enabled = false;

    /** @var array<string, int> number of build() calls per entity and remote type */
    public static array $builds = [];

    private readonly SyncEntity $entity;

    private readonly RemoteType $remoteType;

    public function __construct(
        string $entity,
        string $remoteType,
        private readonly Connection $connection,
        private readonly CustomerAggregateLoader $aggregates,
        private readonly ?PayloadBuilderInterface $inner = null,
    ) {
        $this->entity = SyncEntity::from($entity);
        $this->remoteType = RemoteType::from($remoteType);
    }

    public static function reset(bool $enabled = false): void
    {
        self::$enabled = $enabled;
        self::$builds = [];
    }

    public function entity(): SyncEntity
    {
        return $this->entity;
    }

    public function remoteType(): RemoteType
    {
        return $this->remoteType;
    }

    public function module(): Module
    {
        return match ($this->remoteType) {
            RemoteType::Contact => Module::Contacts,
            RemoteType::Product => Module::ProductCatalog,
            default => Module::DeepData,
        };
    }

    public function build(array $entityIds, ConnectionEntity $connection, Context $context): array
    {
        if (!self::$enabled && $this->inner !== null) {
            return $this->inner->build($entityIds, $connection, $context);
        }
        if (!self::$enabled || $entityIds === []) {
            return [];
        }

        $key = $this->entity->value . ':' . $this->remoteType->value;
        self::$builds[$key] = (self::$builds[$key] ?? 0) + 1;

        $rows = $this->connection->fetchAllAssociative(
            $this->sql(),
            ['ids' => Uuid::fromHexToBytesList($entityIds), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ['ids' => ArrayParameterType::BINARY],
        );

        $aggregates = [];
        if ($this->entity === SyncEntity::Customer) {
            $channels = $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(`sales_channel_id`)) FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = ?',
                [Uuid::fromHexToBytes($connection->getId())],
            );
            $aggregates = $this->aggregates->load($entityIds, array_values(array_filter($channels, 'is_string')));
        }

        $drafts = [];
        foreach ($rows as $row) {
            $id = $row['id'];
            if (!\is_string($id)) {
                continue;
            }
            $channel = $row['channel'] ?? null;
            unset($row['id'], $row['channel']);
            if (isset($aggregates[$id])) {
                $row['aggregates'] = $aggregates[$id]->toArray();
            }
            $drafts[$id] = new PayloadDraft(\is_string($channel) ? $channel : null, $row);
        }

        return $drafts;
    }

    private function sql(): string
    {
        return match ($this->entity) {
            SyncEntity::Customer => 'SELECT LOWER(HEX(c.`id`)) AS `id`, LOWER(HEX(c.`sales_channel_id`)) AS `channel`, c.`email`,
                    c.`first_name`, c.`last_name`, LOWER(HEX(c.`customer_group_id`)) AS `group_id`,
                    (SELECT MAX(t.`name`) FROM `customer_group_translation` t WHERE t.`customer_group_id` = c.`customer_group_id`) AS `group_name`,
                    (SELECT GROUP_CONCAT(a.`city` ORDER BY a.`id`) FROM `customer_address` a WHERE a.`customer_id` = c.`id`) AS `cities`,
                    (SELECT COUNT(*) FROM `customer_tag` ct WHERE ct.`customer_id` = c.`id`) AS `tags`,
                    (SELECT MAX(nr.`status`) FROM `newsletter_recipient` nr WHERE nr.`email` = c.`email` AND nr.`sales_channel_id` = c.`sales_channel_id`) AS `newsletter`
                FROM `customer` c WHERE c.`id` IN (:ids)',
            SyncEntity::NewsletterRecipient => 'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`sales_channel_id`)) AS `channel`, `email`, `status`
                FROM `newsletter_recipient` WHERE `id` IN (:ids)',
            SyncEntity::Order => 'SELECT LOWER(HEX(o.`id`)) AS `id`, LOWER(HEX(o.`sales_channel_id`)) AS `channel`, o.`order_number`,
                    o.`amount_total`, s.`technical_name` AS `state`,
                    (SELECT GROUP_CONCAT(ds.`technical_name`) FROM `order_delivery` d JOIN `state_machine_state` ds ON ds.`id` = d.`state_id`
                        WHERE d.`order_id` = o.`id` AND d.`order_version_id` = o.`version_id`) AS `deliveries`,
                    (SELECT GROUP_CONCAT(ts.`technical_name`) FROM `order_transaction` t JOIN `state_machine_state` ts ON ts.`id` = t.`state_id`
                        WHERE t.`order_id` = o.`id` AND t.`order_version_id` = o.`version_id`) AS `transactions`,
                    (SELECT SUM(li.`quantity`) FROM `order_line_item` li WHERE li.`order_id` = o.`id` AND li.`order_version_id` = o.`version_id`) AS `quantity`
                FROM `order` o JOIN `state_machine_state` s ON s.`id` = o.`state_id`
                WHERE o.`id` IN (:ids) AND o.`version_id` = :live',
            SyncEntity::Product => 'SELECT LOWER(HEX(p.`id`)) AS `id`, p.`product_number`, p.`stock`,
                    COALESCE(p.`price`, parent.`price`) AS `price`,
                    COALESCE(t.`name`, pt.`name`) AS `name`,
                    (SELECT COUNT(*) FROM `product_price` pp WHERE pp.`product_id` IN (p.`id`, p.`parent_id`)) AS `prices`,
                    (SELECT COUNT(*) FROM `product_media` pm WHERE pm.`product_id` = p.`id`) AS `media`,
                    (SELECT GROUP_CONCAT(LOWER(HEX(pc.`category_id`)) ORDER BY pc.`category_id`) FROM `product_category` pc WHERE pc.`product_id` = p.`id`) AS `categories`,
                    (SELECT GROUP_CONCAT(su.`seo_path_info` ORDER BY su.`seo_path_info`) FROM `seo_url` su WHERE su.`foreign_key` = p.`id`
                        AND su.`route_name` = \'frontend.detail.page\') AS `seo`
                FROM `product` p
                LEFT JOIN `product` parent ON parent.`id` = p.`parent_id` AND parent.`version_id` = p.`version_id`
                LEFT JOIN `product_translation` t ON t.`product_id` = p.`id` AND t.`product_version_id` = p.`version_id`
                    AND t.`language_id` = UNHEX(\'' . Defaults::LANGUAGE_SYSTEM . '\')
                LEFT JOIN `product_translation` pt ON pt.`product_id` = p.`parent_id` AND pt.`product_version_id` = p.`version_id`
                    AND pt.`language_id` = UNHEX(\'' . Defaults::LANGUAGE_SYSTEM . '\')
                WHERE p.`id` IN (:ids) AND p.`version_id` = :live',
            SyncEntity::WishlistProduct, SyncEntity::ProductReview => throw new \LogicException('Custom object records have their own builders.'),
        };
    }
}
