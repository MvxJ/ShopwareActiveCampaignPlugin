<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Ecom;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Ecom\Cart\SyncCartHandler;
use Mvx\ActiveCampaign\Ecom\Cart\SyncCartMessage;
use Mvx\ActiveCampaign\Ecom\Delete\DeleteEcomRecordHandler;
use Mvx\ActiveCampaign\Ecom\Delete\DeleteEcomRecordMessage;
use Mvx\ActiveCampaign\Ecom\Product\DeleteProductsHandler;
use Mvx\ActiveCampaign\Ecom\Product\DeleteProductsMessage;
use Mvx\ActiveCampaign\Ecom\Settings\EcomSettingsProvider;
use Mvx\ActiveCampaign\Indexer\ProductChangesHandler;
use Mvx\ActiveCampaign\Indexer\ProductChangesMessage;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\TestPayloadBuilder;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\QuantityPriceDefinition;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTax;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Content\Test\Product\ProductBuilder;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Stub\Framework\IdsCollection;
use Shopware\Core\Test\TestDefaults;

/**
 * A connection with DeepData and abandoned carts on, the production e-commerce builders, a DeepData
 * connection (id 100) that started yesterday, orders and products with realistic amounts, and a
 * queue runner. Use with the traits of IndexerTestBehaviour.
 */
trait EcomTestBehaviour
{
    private const DEEP_DATA_ID = 100;

    /** @var array<string, int> handled envelopes per transport */
    private array $handled = [];

    private function setUpEcom(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        TestPayloadBuilder::reset(false);
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set(Module::DeepData->configKey(), true);
        $config->set(Module::AbandonedCart->configKey(), true);
        $config->set(Module::Contacts->configKey(), false);
        $this->setModuleToggles($this->connectionId, ['contacts' => false, 'deepData' => true, 'abandonedCart' => true]);
        $this->db()->executeStatement(
            'UPDATE `activecampaign_connection` SET `deep_data_connection_id` = ?, `deep_data_since` = ? WHERE `id` = ?',
            [(string) self::DEEP_DATA_ID, self::utc('-1 day'), Uuid::fromHexToBytes($this->connectionId)],
        );
        $this->resetEcomSettings();
        $this->handled = [];
    }

    private function resetEcomSettings(): void
    {
        $settings = static::getContainer()->get(EcomSettingsProvider::class);
        static::assertInstanceOf(EcomSettingsProvider::class, $settings);
        $settings->reset();
    }

    private function setConnectionColumn(string $column, string|int $value): void
    {
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `' . $column . '` = ? WHERE `id` = ?', [$value, Uuid::fromHexToBytes($this->connectionId)]);
        $this->resetEcomSettings();
        $this->resetConnections();
    }

    /**
     * Handles the plugin's queued messages (live and bulk, delays ignored) until both are empty.
     */
    private function runQueue(int $limit = 200, bool $drain = true): void
    {
        $this->drainCoreQueue();
        $this->activeCampaign->requests = [];
        for ($i = 0; $i < $limit; ++$i) {
            $envelope = null;
            foreach ([QueueName::LIVE, QueueName::BULK] as $name) {
                $sent = array_values([...$this->memoryTransport($name)->getSent()]);
                $envelope = $sent[$this->handled[$name] ?? 0] ?? null;
                if ($envelope !== null) {
                    $this->handled[$name] = ($this->handled[$name] ?? 0) + 1;

                    break;
                }
            }
            if ($envelope === null) {
                return;
            }
            $message = $envelope->getMessage();
            match (true) {
                $message instanceof AbstractSyncRecordsMessage => $this->service(SyncRecordsHandler::class)($message),
                $message instanceof SyncCartMessage => $this->service(SyncCartHandler::class)($message),
                $message instanceof DeleteEcomRecordMessage => $this->service(DeleteEcomRecordHandler::class)($message),
                $message instanceof DeleteProductsMessage => $this->service(DeleteProductsHandler::class)($message),
                $message instanceof ProductChangesMessage => $this->service(ProductChangesHandler::class)($message),
                default => null,
            };
        }
        if ($drain) {
            static::fail('The queue did not drain.');
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = static::getContainer()->get($class);
        static::assertInstanceOf($class, $service);

        return $service;
    }

    /**
     * @return list<string> "METHOD path" of the requests of the last runQueue()
     */
    private function calls(): array
    {
        return array_map(static fn (array $request): string => $request['method'] . ' ' . $request['path'], $this->activeCampaign->requests);
    }

    /**
     * Body of the last request to "METHOD path".
     *
     * @return array<string, mixed>
     */
    private function bodyOf(string $call): array
    {
        foreach (array_reverse($this->activeCampaign->requests) as $request) {
            if ($request['method'] . ' ' . $request['path'] === $call) {
                $body = json_decode((string) $request['body'], true);
                static::assertIsArray($body);
                $inner = $body[array_key_first($body)] ?? null;
                static::assertIsArray($inner);

                /** @var array<string, mixed> $inner */
                return $inner;
            }
        }
        static::fail('No request ' . $call . ' in ' . implode(', ', $this->calls()));
    }

    private function state(SyncEntity $entity, string $entityId, RemoteType $remoteType): ?SyncStateRecord
    {
        return $this->store()->find($this->key($entity, $entityId, $this->connectionId, $remoteType));
    }

    /**
     * A visible product with category, cover image and SEO URL in the test sales channel.
     */
    private function newCatalogProduct(string $number, float $price = 50.0): string
    {
        $ids = new IdsCollection();
        /** @var array<string, mixed> $product */
        $product = (new ProductBuilder($ids, $number))
            ->name('Runner ' . $number)
            ->price($price)
            ->category('Shoes ' . $number)
            ->cover('cover-' . $number)
            ->visibility()
            ->build();
        $this->repo('product')->create([$product], Context::createDefaultContext());
        $productId = $ids->get($number);
        $this->db()->executeStatement(
            'UPDATE `media` m JOIN `product_media` pm ON pm.`media_id` = m.`id` SET m.`path` = ? WHERE pm.`id` = ?',
            ['media/ab/cd/' . $number . '.jpg', Uuid::fromHexToBytes($ids->get('cover-' . $number))],
        );
        $this->repo('seo_url')->create([[
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
            'foreignKey' => $productId,
            'routeName' => 'frontend.detail.page',
            'pathInfo' => '/detail/' . $productId,
            'seoPathInfo' => 'shoes/runner-' . $number,
            'isCanonical' => true,
        ]], Context::createDefaultContext());

        return $productId;
    }

    /**
     * An order (live version, with an open payment) of a new guest customer: each product twice at
     * 50, a promotion of -10 and shipping 4.99, gross 19 % tax.
     *
     * @param list<string>         $productIds
     * @param array<string, mixed> $override
     *
     * @return array{orderId: string, customerId: string, email: string, deepLinkCode: string}
     */
    private function placeOrder(array $productIds, array $override = [], ?string $customerId = null): array
    {
        $orderId = Uuid::randomHex();
        $email = 'buyer-' . substr($orderId, 0, 10) . '@example.com';
        $noTax = static fn (float $unit, float $total, int $quantity = 1): CalculatedPrice => new CalculatedPrice($unit, $total, new CalculatedTaxCollection(), new TaxRuleCollection(), $quantity);
        $address = [
            'id' => $addressId = Uuid::randomHex(),
            'salutationId' => $this->getValidSalutationId(),
            'firstName' => 'Floy',
            'lastName' => 'Glover',
            'zipcode' => '59438',
            'city' => 'Stellaberg',
            'street' => 'street',
            'countryId' => $this->getValidCountryId(),
        ];

        $lines = [];
        foreach ($productIds as $index => $productId) {
            $lines[] = [
                'id' => Uuid::randomHex(),
                'identifier' => $productId,
                'productId' => $productId,
                'referencedId' => $productId,
                'quantity' => 2,
                'type' => 'product',
                'label' => 'Runner ' . $index,
                'payload' => ['productNumber' => 'SKU-' . $index],
                'price' => $noTax(50.0, 100.0, 2),
                'priceDefinition' => new QuantityPriceDefinition(50.0, new TaxRuleCollection(), 2),
                'good' => true,
                'position' => $index + 1,
            ];
        }
        $firstLineId = $lines[0]['id'] ?? null;
        $lines[] = [
            'identifier' => 'promotion',
            'quantity' => 1,
            'type' => 'promotion',
            'label' => 'Winter sale',
            'payload' => ['discountScope' => 'cart', 'code' => 'WINTER'],
            'price' => $noTax(-10.0, -10.0),
            'priceDefinition' => new QuantityPriceDefinition(-10.0, new TaxRuleCollection()),
            'good' => false,
            'position' => 99,
        ];
        $positionTotal = 100.0 * \count($productIds) - 10.0;
        $total = $positionTotal + 4.99;
        $tax = round($total - $total / 1.19, 2);

        $customer = $customerId === null ? [
            'id' => $customerId = Uuid::randomHex(),
            'email' => $email,
            'firstName' => 'Noe',
            'lastName' => 'Hill',
            'salutationId' => $this->getValidSalutationId(),
            'customerNumber' => 'G-' . substr($orderId, 0, 8),
            'guest' => true,
            'groupId' => TestDefaults::FALLBACK_CUSTOMER_GROUP,
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'defaultPaymentMethodId' => $this->getValidPaymentMethodId(),
            'defaultBillingAddressId' => $addressId,
            'defaultShippingAddressId' => $addressId,
            'addresses' => [$address],
        ] : null;

        $order = array_replace([
            'id' => $orderId,
            'orderNumber' => 'AC-' . substr($orderId, 0, 10),
            'price' => new CartPrice($total - $tax, $total, $positionTotal, new CalculatedTaxCollection([new CalculatedTax($tax, 19.0, $total)]), new TaxRuleCollection(), CartPrice::TAX_STATE_GROSS),
            'shippingCosts' => $noTax(4.99, 4.99),
            'stateId' => $this->stateId('order.state', 'open'),
            'versionId' => Defaults::LIVE_VERSION,
            'paymentMethodId' => $this->getValidPaymentMethodId(),
            'currencyId' => Defaults::CURRENCY,
            'currencyFactor' => 1.0,
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'orderDateTime' => self::utc('now'),
            'itemRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true],
            'totalRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true],
            'deepLinkCode' => $orderId,
            'billingAddressId' => $addressId,
            'addresses' => [$address],
            'lineItems' => $lines,
            'deliveries' => [[
                'stateId' => $this->stateId('order_delivery.state', 'open'),
                'shippingMethodId' => $this->getValidShippingMethodId(),
                'shippingCosts' => $noTax(4.99, 4.99),
                'shippingDateEarliest' => date(Defaults::STORAGE_DATE_FORMAT),
                'shippingDateLatest' => date(Defaults::STORAGE_DATE_FORMAT),
                'shippingOrderAddressId' => $addressId,
                'positions' => [['price' => $noTax(50.0, 100.0, 2), 'orderLineItemId' => $firstLineId]],
            ]],
            'transactions' => [[
                'paymentMethodId' => $this->getValidPaymentMethodId(),
                'stateId' => $this->stateId('order_transaction.state', 'open'),
                'amount' => $noTax($total, $total),
            ]],
            'orderCustomer' => array_filter([
                'email' => $email,
                'firstName' => 'Noe',
                'lastName' => 'Hill',
                'salutationId' => $this->getValidSalutationId(),
                'customerId' => $customer === null ? $customerId : null,
                'customer' => $customer,
            ]),
        ], $override);

        $this->repo('order')->create([$order], Context::createDefaultContext());

        return ['orderId' => $orderId, 'customerId' => $customerId, 'email' => $email, 'deepLinkCode' => $orderId];
    }

    private function stateId(string $machine, string $state): string
    {
        $id = $this->db()->fetchOne(
            'SELECT LOWER(HEX(s.`id`)) FROM `state_machine_state` s JOIN `state_machine` m ON m.`id` = s.`state_machine_id`
             WHERE m.`technical_name` = ? AND s.`technical_name` = ?',
            [$machine, $state],
        );
        static::assertIsString($id);

        return $id;
    }

    private function childId(string $table, string $orderId): string
    {
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`id`)) FROM `' . $table . '` WHERE `order_id` = ? LIMIT 1', [Uuid::fromHexToBytes($orderId)]);
        static::assertIsString($id);

        return $id;
    }

    private static function utc(string $time): string
    {
        return (new \DateTimeImmutable($time, new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
