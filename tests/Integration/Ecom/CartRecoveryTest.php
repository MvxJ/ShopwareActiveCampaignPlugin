<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Ecom;

use Mvx\ActiveCampaign\Ecom\Cart\CartRecoverySigner;
use Mvx\ActiveCampaign\Ecom\Cart\CartStore;
use Mvx\ActiveCampaign\Storefront\Cart\CartRecoveryController;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Content\Test\Product\ProductBuilder;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Test\TestCaseBase\SalesChannelApiTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextServiceInterface;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextServiceParameters;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\Stub\Framework\IdsCollection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Recovery link of an abandoned cart in a real storefront request: a valid link in a second sales
 * channel restores the products in the cart's domain (language) and currency without logging in;
 * a tampered link is a 404.
 */
#[CoversClass(CartRecoveryController::class)]
#[CoversClass(CartRecoverySigner::class)]
final class CartRecoveryTest extends TestCase
{
    use ConnectionTestBehaviour;
    use EcomTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SalesChannelApiTestBehaviour;
    use SyncTestBehaviour;

    private string $host;

    private string $channelId;

    private string $germanDomainId;

    private string $currencyId;

    protected function setUp(): void
    {
        $this->setUpEcom();
        $this->host = 'recover-' . substr(Uuid::randomHex(), 0, 8) . '.test';
        $this->channelId = Uuid::randomHex();
        $this->germanDomainId = Uuid::randomHex();
        $this->currencyId = $this->currency('CHF');
        $this->createSalesChannel([
            'id' => $this->channelId,
            'languages' => [['id' => Defaults::LANGUAGE_SYSTEM], ['id' => $this->getDeDeLanguageId()]],
            'currencies' => [['id' => Defaults::CURRENCY], ['id' => $this->currencyId]],
            'domains' => [
                ['languageId' => Defaults::LANGUAGE_SYSTEM, 'currencyId' => Defaults::CURRENCY, 'snippetSetId' => $this->getSnippetSetIdForLocale('en-GB'), 'url' => 'http://' . $this->host],
                ['id' => $this->germanDomainId, 'languageId' => $this->getDeDeLanguageId(), 'currencyId' => Defaults::CURRENCY, 'snippetSetId' => $this->getSnippetSetIdForLocale('de-DE'), 'url' => 'http://' . $this->host . '/de'],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testSignedLinkRestoresTheCartInItsDomainAndCurrency(): void
    {
        $ids = new IdsCollection();
        $number = 'ac-recover-' . substr(Uuid::randomHex(), 0, 6);
        /** @var array<string, mixed> $product */
        $product = (new ProductBuilder($ids, $number))->price(20.0)->visibility($this->channelId)->build();
        $this->repo('product')->create([$product], Context::createDefaultContext());
        $productId = $ids->get($number);
        $cart = $this->cartRow($productId, 2);
        $signer = $this->service(CartRecoverySigner::class);

        $browser = $this->browser();
        // opened on the English domain: redirected to the cart's (German) domain
        $browser->request('GET', $signer->url($cart, 'http://' . $this->host));
        static::assertSame(302, $browser->getResponse()->getStatusCode());
        static::assertSame($signer->url($cart, 'http://' . $this->host . '/de'), $browser->getResponse()->headers->get('Location'));

        // the cart's currency is switched, then the products are added
        $browser->request('GET', (string) $browser->getResponse()->headers->get('Location'));
        static::assertSame(302, $browser->getResponse()->getStatusCode());
        static::assertStringEndsWith('?currency=1', (string) $browser->getResponse()->headers->get('Location'));
        $browser->request('GET', (string) $browser->getResponse()->headers->get('Location'));
        static::assertSame(302, $browser->getResponse()->getStatusCode());
        static::assertStringEndsWith('/de/checkout/cart', (string) $browser->getResponse()->headers->get('Location'));

        $token = $this->db()->fetchOne(
            'SELECT `token` FROM `sales_channel_api_context` WHERE `sales_channel_id` = ? ORDER BY `updated_at` DESC LIMIT 1',
            [Uuid::fromHexToBytes($this->channelId)],
        );
        static::assertIsString($token);
        $contextService = static::getContainer()->get(SalesChannelContextService::class);
        static::assertInstanceOf(SalesChannelContextServiceInterface::class, $contextService);
        $context = $contextService->get(new SalesChannelContextServiceParameters($this->channelId, $token, $this->getDeDeLanguageId(), null, $this->germanDomainId));
        static::assertSame($this->currencyId, $context->getCurrencyId());
        static::assertNull($context->getCustomer(), 'never logged in');
        $restored = $this->service(CartService::class)->getCart($token, $context)->getLineItems();
        $referenced = [];
        foreach ($restored as $item) {
            $referenced[] = $item->getReferencedId();
        }
        static::assertSame([$productId], $referenced);
        static::assertSame(2, $restored->first()?->getQuantity());

        // opened again: nothing is added twice
        $browser->request('GET', $signer->url($cart, 'http://' . $this->host . '/de') . '?currency=1');
        static::assertSame(2, $this->service(CartService::class)->getCart($token, $context)->getLineItems()->first()?->getQuantity());
    }

    public function testTamperedOrForeignLinksAreNotFound(): void
    {
        $cart = $this->cartRow(Uuid::randomHex(), 1);
        $signer = $this->service(CartRecoverySigner::class);
        $browser = $this->browser();

        $browser->request('GET', 'http://' . $this->host . '/de' . CartRecoverySigner::PATH . $cart->id . '/' . strrev($signer->sign($cart)));
        static::assertSame(404, $browser->getResponse()->getStatusCode());

        $browser->request('GET', 'http://' . $this->host . '/de' . CartRecoverySigner::PATH . Uuid::randomHex() . '/' . $signer->sign($cart));
        static::assertSame(404, $browser->getResponse()->getStatusCode());

        // expired link
        $this->db()->executeStatement('UPDATE `activecampaign_cart` SET `created_at` = ? WHERE `id` = ?', [self::utc('-31 days'), Uuid::fromHexToBytes($cart->id)]);
        $expired = $this->service(CartStore::class)->find($cart->id);
        static::assertNotNull($expired);
        $browser->request('GET', $signer->url($expired, 'http://' . $this->host . '/de'));
        static::assertSame(404, $browser->getResponse()->getStatusCode());
    }

    private function cartRow(string $productId, int $quantity): \Mvx\ActiveCampaign\Ecom\Cart\CartRecord
    {
        $token = Uuid::randomHex();
        $store = $this->service(CartStore::class);
        $store->capture(
            $this->connectionId,
            $this->channelId,
            $this->germanDomainId,
            $this->getDeDeLanguageId(),
            $this->currencyId,
            $this->newCustomerId(),
            $token,
            ['lines' => [['productId' => $productId, 'quantity' => $quantity, 'unitPrice' => 2000, 'label' => 'Runner']], 'totalPrice' => 2000 * $quantity, 'currency' => 'CHF'],
            new \DateTimeImmutable(),
        );
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `activecampaign_cart` WHERE `active_token` = ?', [$token]);
        static::assertIsString($id);
        $cart = $store->find($id);
        static::assertNotNull($cart);

        return $cart;
    }

    private function browser(): KernelBrowser
    {
        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $browser->followRedirects(false);

        return $browser;
    }

    private function currency(string $iso): string
    {
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `currency` WHERE `iso_code` = ?', [$iso]);
        if (\is_string($id)) {
            return $id;
        }
        $id = Uuid::randomHex();
        $this->repo('currency')->create([[
            'id' => $id,
            'isoCode' => $iso,
            'factor' => 1.1,
            'symbol' => $iso,
            'shortName' => $iso,
            'name' => $iso,
            'itemRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true],
            'totalRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true],
        ]], Context::createDefaultContext());

        return $id;
    }
}
