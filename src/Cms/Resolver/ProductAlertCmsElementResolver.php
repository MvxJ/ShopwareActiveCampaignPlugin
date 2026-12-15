<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Cms\Resolver;

use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\DataResolver\CriteriaCollection;
use Shopware\Core\Content\Cms\DataResolver\Element\AbstractCmsElementResolver;
use Shopware\Core\Content\Cms\DataResolver\Element\ElementDataCollection;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\EntityResolverContext;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\ResolverContext;
use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * "Product alert" element: the product of a product page layout, else the configured product. The
 * storefront template renders the same "notify me" form as the buy widget.
 */
final class ProductAlertCmsElementResolver extends AbstractCmsElementResolver
{
    public const TYPE = 'mvx-ac-product-alert';

    public function getType(): string
    {
        return self::TYPE;
    }

    public function collect(CmsSlotEntity $slot, ResolverContext $resolverContext): ?CriteriaCollection
    {
        if (self::pageProduct($resolverContext) !== null) {
            return null;
        }
        $productId = self::configuredProduct($slot);
        if ($productId === null) {
            return null;
        }
        $collection = new CriteriaCollection();
        $collection->add('mvx_ac_product_alert_' . $slot->getUniqueIdentifier(), ProductDefinition::class, new Criteria([$productId]));

        return $collection;
    }

    public function enrich(CmsSlotEntity $slot, ResolverContext $resolverContext, ElementDataCollection $result): void
    {
        $product = self::pageProduct($resolverContext);
        $productId = self::configuredProduct($slot);
        if ($product === null && $productId !== null) {
            $loaded = $result->get('mvx_ac_product_alert_' . $slot->getUniqueIdentifier())?->getEntities()->get($productId);
            $product = $loaded instanceof SalesChannelProductEntity ? $loaded : null;
        }
        $title = $slot->getFieldConfig()->get('title')?->getStringValue() ?? '';

        $slot->setData(new ArrayStruct(['product' => $product, 'title' => trim($title)], 'mvx_ac_product_alert'));
    }

    private static function pageProduct(ResolverContext $resolverContext): ?SalesChannelProductEntity
    {
        if (!$resolverContext instanceof EntityResolverContext) {
            return null;
        }
        $entity = $resolverContext->getEntity();

        return $entity instanceof SalesChannelProductEntity ? $entity : null;
    }

    private static function configuredProduct(CmsSlotEntity $slot): ?string
    {
        $value = $slot->getFieldConfig()->get('product')?->getValue();

        return \is_string($value) && Uuid::isValid($value) ? strtolower($value) : null;
    }
}
