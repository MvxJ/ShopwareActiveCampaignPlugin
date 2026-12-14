<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Ecom;

use Mvx\ActiveCampaign\Ecom\Cart\CartCaptureSubscriber;
use Mvx\ActiveCampaign\Ecom\Cart\CartRecord;
use Mvx\ActiveCampaign\Ecom\Cart\CartScanner;
use Mvx\ActiveCampaign\Ecom\Cart\CartStatus;
use Mvx\ActiveCampaign\Ecom\Cart\CartStore;
use Mvx\ActiveCampaign\Ecom\Cart\SyncCartHandler;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItemFactoryRegistry;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;

/**
 * Acceptance criteria of abandoned carts against a fake ActiveCampaign: capture on save, the
 * delay and maximum age of the scan, the consent gate, the send with externalcheckoutid and a past
 * abandonedDate, the conversion by the order and a new checkout id for the next cart of the token,
 * and the remote delete of an emptied cart.
 */
#[CoversClass(CartCaptureSubscriber::class)]
#[CoversClass(CartStore::class)]
#[CoversClass(CartScanner::class)]
#[CoversClass(SyncCartHandler::class)]
final class AbandonedCartTest extends TestCase
{
    use ConnectionTestBehaviour;
    use EcomTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    protected function setUp(): void
    {
        $this->setUpEcom();
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testCartIsSentAfterTheDelayOnlyWithConsent(): void
    {
        $customerId = $this->newCustomerId();
        $product = $this->newCatalogProduct('ac-cart-' . substr(Uuid::randomHex(), 0, 6), 25.0);
        $context = $this->context($customerId);
        $this->addToCart($context, $product, 3);
        $this->runQueue();

        $cart = $this->activeCart($context);
        static::assertSame(CartStatus::Open, $cart->status);
        static::assertSame([['productId' => $product, 'quantity' => 3, 'unitPrice' => 2500, 'label' => $cart->lines()[0]['label']]], $cart->lines());
        static::assertSame(0, $this->scan(), 'younger than the delay (60 minutes)');

        // no newsletter consent (default option): never sent
        $this->age($cart->id, '-61 minutes');
        static::assertSame(1, $this->scan());
        $this->runQueue();
        static::assertNotContains('POST ecomOrders', $this->calls());
        static::assertSame(CartStatus::Expired, $this->cart($cart->id)->status);

        // with consent the next cart of the token is sent as an abandoned cart
        $this->repo('newsletter_recipient')->create([[
            'email' => $this->customerEmail($customerId),
            'status' => 'direct',
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => $context->getLanguageId(),
            'hash' => Uuid::randomHex(),
        ]], Context::createDefaultContext());
        $this->addToCart($context, $product, 1);
        $next = $this->activeCart($context);
        static::assertNotSame($cart->id, $next->id);
        $this->age($next->id, '-2 hours');
        $this->scan();
        $this->runQueue();

        $body = $this->bodyOf('POST ecomOrders');
        static::assertSame($next->id, $body['externalcheckoutid']);
        static::assertArrayNotHasKey('externalid', $body);
        static::assertSame([1, 100, 'EUR', 10000], [$body['source'], $body['connectionid'], $body['currency'], $body['totalPrice']]);
        static::assertLessThan(new \DateTimeImmutable('-1 hour'), new \DateTimeImmutable(\is_string($body['abandonedDate']) ? $body['abandonedDate'] : ''), 'abandoned in the past');
        static::assertStringContainsString('/mvx-active-campaign/cart/recover/' . $next->id . '/', \is_string($body['orderUrl']) ? $body['orderUrl'] : '');
        static::assertIsArray($body['orderProducts']);
        static::assertSame(4, array_sum(array_column($body['orderProducts'], 'quantity')), 'the whole cart of the token');
        $sent = $this->cart($next->id);
        static::assertSame(CartStatus::Abandoned, $sent->status);
        static::assertNotNull($sent->remoteId);

        // a change opens it again: the next scan updates the same remote cart
        $this->addToCart($context, $product, 1);
        $this->age($next->id, '-2 hours');
        $this->scan();
        $this->runQueue();
        static::assertContains('PUT ecomOrders/' . $sent->remoteId, $this->calls());
        static::assertNotContains('POST ecomOrders', $this->calls());
    }

    public function testCartsOlderThanTheMaximumAgeExpire(): void
    {
        $this->setConnectionColumn('abandoned_cart_consent', 'all');
        $product = $this->newCatalogProduct('ac-old-' . substr(Uuid::randomHex(), 0, 6));
        $context = $this->context($this->newCustomerId());
        $this->addToCart($context, $product, 1);
        $cart = $this->activeCart($context);
        $this->age($cart->id, '-8 days');

        static::assertSame(0, $this->scan());
        static::assertSame(CartStatus::Expired, $this->cart($cart->id)->status);
    }

    public function testOrderConvertsTheSentCartAndTheNextCartGetsANewCheckoutId(): void
    {
        $this->setConnectionColumn('abandoned_cart_consent', 'all');
        $customerId = $this->newCustomerId();
        $product = $this->newCatalogProduct('ac-conv-' . substr(Uuid::randomHex(), 0, 6));
        $context = $this->context($customerId);
        $this->addToCart($context, $product, 1);
        $first = $this->activeCart($context);
        $this->age($first->id, '-2 hours');
        $this->scan();
        $this->runQueue();
        $cartRemoteId = $this->cart($first->id)->remoteId;
        static::assertNotNull($cartRemoteId);

        $cartService = $this->service(CartService::class);
        $orderId = $cartService->order($cartService->getCart($context->getToken(), $context), $context, new RequestDataBag());
        static::assertSame(CartStatus::Converted, $this->cart($first->id)->status);
        $this->runQueue();

        static::assertContains('PUT ecomOrders/' . $cartRemoteId, $this->calls(), 'the cart becomes the order');
        static::assertNotContains('POST ecomOrders', $this->calls());
        static::assertSame($orderId, $this->activeCampaign->ecomOrders[(int) $cartRemoteId]['externalid'] ?? null);

        // the next cart of the same token is a new abandoned cart; the order stays untouched
        $this->addToCart($context, $product, 2);
        $second = $this->activeCart($context);
        static::assertNotSame($first->id, $second->id);
        $this->age($second->id, '-2 hours');
        $this->scan();
        $this->runQueue();
        static::assertSame($second->id, $this->bodyOf('POST ecomOrders')['externalcheckoutid']);
        static::assertNotContains('PUT ecomOrders/' . $cartRemoteId, $this->calls());
        static::assertSame($orderId, $this->activeCampaign->ecomOrders[(int) $cartRemoteId]['externalid'] ?? null);
    }

    public function testEmptiedCartExpiresAndItsRemoteCartIsDeleted(): void
    {
        $this->setConnectionColumn('abandoned_cart_consent', 'all');
        $product = $this->newCatalogProduct('ac-empty-' . substr(Uuid::randomHex(), 0, 6));
        $context = $this->context($this->newCustomerId());
        $this->addToCart($context, $product, 1);
        $cart = $this->activeCart($context);
        $this->age($cart->id, '-2 hours');
        $this->scan();
        $this->runQueue();
        $remoteId = $this->cart($cart->id)->remoteId;

        $cartService = $this->service(CartService::class);
        $shopCart = $cartService->getCart($context->getToken(), $context);
        $lineItem = $shopCart->getLineItems()->first();
        static::assertInstanceOf(LineItem::class, $lineItem);
        $cartService->remove($shopCart, $lineItem->getId(), $context);
        $this->runQueue();

        static::assertSame(CartStatus::Expired, $this->cart($cart->id)->status);
        static::assertSame(['DELETE ecomOrders/' . $remoteId], $this->calls());
    }

    private function context(string $customerId): SalesChannelContext
    {
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);

        return $factory->create(Uuid::randomHex(), TestDefaults::SALES_CHANNEL, [SalesChannelContextService::CUSTOMER_ID => $customerId]);
    }

    private function addToCart(SalesChannelContext $context, string $productId, int $quantity): void
    {
        $cartService = $this->service(CartService::class);
        $item = $this->service(LineItemFactoryRegistry::class)->create(['type' => LineItem::PRODUCT_LINE_ITEM_TYPE, 'referencedId' => $productId, 'quantity' => $quantity], $context);
        $cartService->add($cartService->getCart($context->getToken(), $context), $item, $context);
    }

    private function activeCart(SalesChannelContext $context): CartRecord
    {
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `activecampaign_cart` WHERE `active_token` = ?', [$context->getToken()]);
        static::assertIsString($id, 'the cart is captured');

        return $this->cart($id);
    }

    private function cart(string $id): CartRecord
    {
        $cart = $this->service(CartStore::class)->find($id);
        static::assertNotNull($cart);

        return $cart;
    }

    private function age(string $cartId, string $modifier): void
    {
        $this->db()->executeStatement('UPDATE `activecampaign_cart` SET `last_change_at` = ?, `created_at` = ? WHERE `id` = ?', [self::utc($modifier), self::utc($modifier), Uuid::fromHexToBytes($cartId)]);
    }

    private function scan(): int
    {
        return $this->service(CartScanner::class)->scan(new \DateTimeImmutable());
    }

    private function customerEmail(string $customerId): string
    {
        $email = $this->db()->fetchOne('SELECT `email` FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]);
        static::assertIsString($email);

        return $email;
    }
}
