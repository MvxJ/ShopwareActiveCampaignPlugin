<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Availability and price of products as an anonymous visitor of the sales channel sees them, in a
 * currency: the `sales_channel.product` repository with a fresh context of the default customer
 * group. Advanced prices that need a rule are not applied (no rules without a customer and a cart).
 */
final readonly class ObservationLoader
{
    /**
     * @param SalesChannelRepository<\Shopware\Core\Content\Product\SalesChannel\SalesChannelProductCollection> $products
     */
    public function __construct(
        #[Autowire(service: SalesChannelContextFactory::class)]
        private AbstractSalesChannelContextFactory $contextFactory,
        #[Autowire(service: 'sales_channel.product.repository')]
        private SalesChannelRepository $products,
    ) {
    }

    public function context(string $salesChannelId, ?string $currencyId = null, ?string $languageId = null): SalesChannelContext
    {
        $options = [];
        if ($currencyId !== null) {
            $options[SalesChannelContextService::CURRENCY_ID] = $currencyId;
        }
        if ($languageId !== null) {
            $options[SalesChannelContextService::LANGUAGE_ID] = $languageId;
        }

        return $this->contextFactory->create(Uuid::randomHex(), $salesChannelId, $options);
    }

    /**
     * @param list<string> $productIds
     *
     * @return array<string, Observation> by product id; every requested id is present
     */
    public function observe(SalesChannelContext $context, array $productIds): array
    {
        $observations = [];
        foreach ($this->load($context, $productIds) as $id => $product) {
            $observations[$id] = self::observation($product);
        }
        foreach ($productIds as $id) {
            $observations[$id] ??= new Observation(false, null);
        }

        return $observations;
    }

    /**
     * Sales channel products of the ids; products the channel does not show are absent.
     *
     * @param list<string> $productIds
     *
     * @return array<string, SalesChannelProductEntity>
     */
    public function load(SalesChannelContext $context, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $criteria = new Criteria(array_values(array_unique($productIds)));
        $criteria->setTitle('mvx-active-campaign::product-alert-observation');
        $products = [];
        foreach ($this->products->search($criteria, $context)->getEntities() as $product) {
            if ($product instanceof SalesChannelProductEntity) {
                $products[$product->getId()] = $product;
            }
        }

        return $products;
    }

    public static function observation(SalesChannelProductEntity $product): Observation
    {
        return new Observation(
            StockRule::inStock((bool) $product->getAvailable(), (int) $product->getStock(), (bool) $product->getIsCloseout(), $product->getMinPurchase()),
            round($product->getCalculatedPrice()->getUnitPrice(), 4),
        );
    }
}
