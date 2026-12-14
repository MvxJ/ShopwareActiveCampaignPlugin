<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Ecom\Url\StorefrontUrlResolver;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Loads catalog products: two cheap pre-queries (existence, parent, children, active, availability,
 * category tree; visibilities) and the sales channel products of one channel through the
 * `sales_channel.product` repository with an anonymous context of the channel (default language,
 * currency and customer group), so prices, inheritance and translations are the storefront's.
 *
 * The anonymous context has no rules, so advanced prices that need a rule are not applied. It is
 * created for every call: a context knows only the taxes, currencies and settings that existed
 * when it was created.
 */
final readonly class ProductRecordLoader
{
    /**
     * @param SalesChannelRepository<\Shopware\Core\Content\Product\SalesChannel\SalesChannelProductCollection> $products
     */
    public function __construct(
        private Connection $connection,
        #[Autowire(service: SalesChannelContextFactory::class)]
        private AbstractSalesChannelContextFactory $contextFactory,
        #[Autowire(service: 'sales_channel.product.repository')]
        private SalesChannelRepository $products,
        private StorefrontUrlResolver $domains,
        private ProductUrlResolver $urls,
    ) {
    }

    /**
     * @param list<string> $productIds
     *
     * @return array<string, ProductRecord> by id; missing products are absent
     */
    public function records(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS `id`, LOWER(HEX(p.`parent_id`)) AS `parent`, COALESCE(p.`child_count`, 0) AS `children`,
                COALESCE(p.`active`, parent.`active`, 0) AS `active`, COALESCE(p.`available`, 0) AS `available`,
                COALESCE(p.`category_tree`, parent.`category_tree`) AS `tree`
             FROM `product` p
             LEFT JOIN `product` parent ON parent.`id` = p.`parent_id` AND parent.`version_id` = p.`version_id`
             WHERE p.`id` IN (:ids) AND p.`version_id` = :live',
            ['ids' => Uuid::fromHexToBytesList($productIds), 'live' => $live],
            ['ids' => ArrayParameterType::BINARY],
        );

        // visibilities of the products and their parents (variants inherit them)
        $owners = $productIds;
        foreach ($rows as $row) {
            if (\is_string($row['parent']) && $row['parent'] !== '') {
                $owners[] = $row['parent'];
            }
        }
        $channelsOf = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`product_id`)) AS `product`, LOWER(HEX(`sales_channel_id`)) AS `channel` FROM `product_visibility`
             WHERE `product_id` IN (:ids) AND `product_version_id` = :live',
            ['ids' => Uuid::fromHexToBytesList(array_values(array_unique($owners))), 'live' => $live],
            ['ids' => ArrayParameterType::BINARY],
        ) as $visibility) {
            $channelsOf[RowValue::string($visibility['product'])][] = RowValue::string($visibility['channel']);
        }

        $records = [];
        foreach ($rows as $row) {
            $id = RowValue::string($row['id']);
            $parent = \is_string($row['parent']) && $row['parent'] !== '' ? $row['parent'] : null;
            $tree = \is_string($row['tree']) ? json_decode($row['tree'], true) : null;
            $records[$id] = new ProductRecord(
                $id,
                $parent,
                is_numeric($row['children']) ? (int) $row['children'] : 0,
                (bool) $row['active'],
                (bool) $row['available'],
                array_values(array_unique([...$channelsOf[$id] ?? [], ...($parent === null ? [] : $channelsOf[$parent] ?? [])])),
                \is_array($tree) ? array_values(array_map(strtolower(...), array_filter($tree, 'is_string'))) : [],
            );
        }

        return $records;
    }

    /**
     * Sales channel products and SEO paths of the ids in the channel; products the channel does not
     * show (inactive, not visible) are absent.
     *
     * @param list<string> $productIds
     *
     * @return array{channel: CatalogChannel, products: array<string, SalesChannelProductEntity>, paths: array<string, string>}
     */
    public function inChannel(string $salesChannelId, array $productIds): array
    {
        $context = $this->contextFactory->create(Uuid::randomHex(), $salesChannelId);
        $domain = $this->domains->load([$salesChannelId])->match($salesChannelId, $context->getLanguageId(), $context->getCurrencyId());
        $channel = new CatalogChannel(
            $salesChannelId,
            $context->getLanguageId(),
            $context->getCurrency()->getIsoCode(),
            $context->getItemRounding()->getDecimals(),
            $context->getSalesChannel()->getNavigationCategoryId(),
            $domain['url'] ?? null,
        );

        $criteria = new Criteria(array_values(array_unique($productIds)));
        $criteria->addAssociation('cover.media.thumbnails');
        $criteria->addAssociation('media.media');
        $criteria->getAssociation('media')->addSorting(new FieldSorting('position'));
        $criteria->addAssociation('manufacturer');
        $criteria->addAssociation('categories');
        $criteria->addAssociation('tags');
        $criteria->addAssociation('options.group');
        $criteria->getAssociation('mainCategories')->addFilter(new EqualsFilter('salesChannelId', $salesChannelId));

        $products = [];
        foreach ($this->products->search($criteria, $context)->getEntities() as $product) {
            if ($product instanceof SalesChannelProductEntity) {
                $products[$product->getId()] = $product;
            }
        }

        return [
            'channel' => $channel,
            'products' => $products,
            'paths' => $this->urls->paths(array_keys($products), $salesChannelId, $channel->languageId),
        ];
    }
}
