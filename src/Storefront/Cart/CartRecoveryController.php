<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Cart;

use Mvx\ActiveCampaign\Ecom\Cart\CartRecord;
use Mvx\ActiveCampaign\Ecom\Cart\CartRecoverySigner;
use Mvx\ActiveCampaign\Ecom\Cart\CartStatus;
use Mvx\ActiveCampaign\Ecom\Cart\CartStore;
use Mvx\ActiveCampaign\Ecom\Settings\EcomSettingsProvider;
use Mvx\ActiveCampaign\Ecom\Url\StorefrontUrlResolver;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItemFactoryRegistry;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\SalesChannelRequest;
use Shopware\Core\System\SalesChannel\SalesChannel\AbstractContextSwitchRoute;
use Shopware\Core\System\SalesChannel\SalesChannel\ContextSwitchRoute;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Framework\Routing\RequestTransformer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Recovery link of an abandoned cart (orderUrl of the cart in ActiveCampaign). A valid signed link
 * adds the cart's products to the visitor's current cart, in the cart's sales channel domain
 * (language) and currency, and redirects to the cart page. It never logs anybody in: a logged-in
 * visitor keeps their own session, others stay anonymous until the checkout.
 *
 * An unknown, tampered or expired link, or a link of another sales channel, is a plain 404.
 */
#[Route(defaults: ['_routeScope' => ['storefront']])]
final class CartRecoveryController extends StorefrontController
{
    public function __construct(
        private readonly CartStore $store,
        private readonly CartRecoverySigner $signer,
        private readonly EcomSettingsProvider $settings,
        private readonly StorefrontUrlResolver $urls,
        private readonly CartService $cartService,
        private readonly LineItemFactoryRegistry $lineItemFactory,
        #[Autowire(service: ContextSwitchRoute::class)]
        private readonly AbstractContextSwitchRoute $contextSwitchRoute,
    ) {
    }

    #[Route(
        path: '/mvx-active-campaign/cart/recover/{cartId}/{signature}',
        name: 'frontend.mvx-active-campaign.cart.recover',
        defaults: ['XmlHttpRequest' => false],
        methods: ['GET'],
    )]
    public function recover(string $cartId, string $signature, Request $request, SalesChannelContext $context): Response
    {
        $cart = Uuid::isValid($cartId) ? $this->store->find(strtolower($cartId)) : null;
        if ($cart === null || $cart->salesChannelId !== $context->getSalesChannelId()
            || !$this->signer->verify($cart, $signature, $this->settings->forConnection($cart->connectionId)->cartLinkDays, new \DateTimeImmutable())) {
            throw $this->createNotFoundException();
        }
        if ($cart->status === CartStatus::Converted) {
            return $this->redirectToRoute('frontend.checkout.cart.page');
        }

        // the cart's domain decides the language (and the default currency)
        $domainId = $request->attributes->get(SalesChannelRequest::ATTRIBUTE_DOMAIN_ID);
        if ($cart->domainId !== null && $domainId !== $cart->domainId) {
            $domain = $this->urls->load([$cart->salesChannelId])->byId($cart->domainId);
            if ($domain !== null) {
                return new RedirectResponse($this->signer->url($cart, $domain['url']));
            }
        }
        if ($context->getCurrencyId() !== $cart->currencyId && !$request->query->has('currency')) {
            $this->contextSwitchRoute->switchContext(new RequestDataBag(['currencyId' => $cart->currencyId]), $context);

            // the next request has the switched currency
            $storefrontUrl = $request->attributes->get(RequestTransformer::STOREFRONT_URL);

            return new RedirectResponse($this->signer->url($cart, \is_string($storefrontUrl) ? $storefrontUrl : $request->getSchemeAndHttpHost()) . '?currency=1');
        }

        $this->restore($cart, $context);

        return $this->redirectToRoute('frontend.checkout.cart.page');
    }

    private function restore(CartRecord $cart, SalesChannelContext $context): void
    {
        $current = $this->cartService->getCart($context->getToken(), $context);
        $items = [];
        $wanted = [];
        foreach ($cart->lines() as $line) {
            $wanted[] = $line['productId'];
            if ($current->getLineItems()->filter(static fn (LineItem $item): bool => $item->getReferencedId() === $line['productId'])->count() > 0) {
                // already in the visitor's cart (e.g. the link was opened twice)
                continue;
            }
            try {
                $items[] = $this->lineItemFactory->create([
                    'type' => LineItem::PRODUCT_LINE_ITEM_TYPE,
                    'referencedId' => $line['productId'],
                    'quantity' => $line['quantity'],
                ], $context);
            } catch (\Throwable) {
                // the product is gone
            }
        }
        $result = $items === [] ? $current : $this->cartService->add($current, $items, $context);

        $restored = 0;
        foreach ($result->getLineItems() as $item) {
            if (\in_array($item->getReferencedId(), $wanted, true)) {
                ++$restored;
            }
        }
        if ($restored < \count($wanted)) {
            $this->addFlash(self::WARNING, $this->trans('mvx-active-campaign.cartRecovery.productsUnavailable'));
        }
        if ($restored > 0) {
            $this->addFlash(self::SUCCESS, $this->trans('mvx-active-campaign.cartRecovery.restored'));
        }
    }
}
