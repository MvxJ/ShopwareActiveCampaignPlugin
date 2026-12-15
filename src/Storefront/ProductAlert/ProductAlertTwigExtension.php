<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\ProductAlert;

use Mvx\ActiveCampaign\ProductAlert\Detection\StockRule;
use Mvx\ActiveCampaign\ProductAlert\Subscribe\AlertSignup;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions of the product alerts. The product page is cached for every visitor, so the form
 * depends on the product and the connection's settings only; the e-mail of a logged-in customer is
 * filled in the browser (private form state).
 *
 *  - mvx_ac_product_alert(context, product): null when no alert is offered, else
 *    {backInStock, priceDrop, consentMode, inStock};
 *  - mvx_ac_product_alerts_available(context): the account menu entry.
 */
final class ProductAlertTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly AlertSignup $signup,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('mvx_ac_product_alert', $this->alert(...)),
            new TwigFunction('mvx_ac_product_alerts_available', $this->accountAvailable(...)),
        ];
    }

    /**
     * @return array{backInStock: bool, priceDrop: bool, consentMode: string, inStock: bool}|null
     */
    public function alert(SalesChannelContext $context, mixed $product): ?array
    {
        if (!$product instanceof SalesChannelProductEntity || !$product->getActive() || $product->getChildCount() > 0) {
            return null;
        }
        $settings = $this->signup->settingsFor($context);
        if ($settings === null) {
            return null;
        }
        $inStock = StockRule::inStock((bool) $product->getAvailable(), (int) $product->getStock(), (bool) $product->getIsCloseout(), $product->getMinPurchase());
        $backInStock = $settings->backInStock && !$inStock;
        $priceDrop = $settings->priceDrop;
        if (!$backInStock && !$priceDrop) {
            return null;
        }

        return ['backInStock' => $backInStock, 'priceDrop' => $priceDrop, 'consentMode' => $settings->consentMode->value, 'inStock' => $inStock];
    }

    public function accountAvailable(SalesChannelContext $context): bool
    {
        $customer = $context->getCustomer();

        return $customer !== null && !$customer->getGuest() && $this->signup->settingsFor($context) !== null;
    }
}
