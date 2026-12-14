<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync;

use Mvx\ActiveCampaign\Sync\Aggregate\CustomerAggregateLoader;
use Mvx\ActiveCampaign\Sync\Aggregate\CustomerAggregates;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\OrderStates;
use Shopware\Core\Content\Test\Product\ProductBuilder;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\Stub\Framework\IdsCollection;
use Shopware\Core\Test\TestDefaults;

#[CoversClass(CustomerAggregateLoader::class)]
#[CoversClass(CustomerAggregates::class)]
final class CustomerAggregateLoaderTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    public function testAggregatesCountLiveOrdersOfTheChannelsInTheDefaultCurrency(): void
    {
        $ids = new IdsCollection();
        foreach (['shoe' => 'shoes', 'shirt' => 'shirts'] as $number => $category) {
            /** @var array<string, mixed> $product */
            $product = (new ProductBuilder($ids, $number))->price(10.0)->category($category)->build();
            $this->repo('product')->create([$product], Context::createDefaultContext());
        }

        $customerId = Uuid::randomHex();
        $this->order($customerId, 30.0, 1.0, '2026-01-10 10:00:00', $ids->get('shoe'), 3);
        $this->order($customerId, 50.0, 2.0, '2026-03-01 09:00:00', $ids->get('shirt'), 1);
        $cancelled = $this->order($customerId, 999.0, 1.0, '2026-04-01 09:00:00', $ids->get('shirt'), 10);
        $this->db()->executeStatement(
            'UPDATE `order` SET `state_id` = (SELECT s.`id` FROM `state_machine_state` s JOIN `state_machine` m ON m.`id` = s.`state_machine_id`
                WHERE m.`technical_name` = ? AND s.`technical_name` = ?) WHERE `id` = ?',
            [OrderStates::STATE_MACHINE, OrderStates::STATE_CANCELLED, Uuid::fromHexToBytes($cancelled)],
        );
        $withoutOrders = $this->newCustomerId();

        $loader = static::getContainer()->get(CustomerAggregateLoader::class);
        static::assertInstanceOf(CustomerAggregateLoader::class, $loader);
        $aggregates = $loader->load([strtoupper($customerId), $withoutOrders], [TestDefaults::SALES_CHANNEL]);

        $customer = $aggregates[$customerId];
        static::assertSame(2, $customer->orderCount, 'the cancelled order does not count');
        static::assertSame(5500, $customer->lifetimeValue, '30.00 + 50.00 / 2');
        static::assertSame(2750, $customer->averageOrderValue);
        static::assertSame('2026-03-01T09:00:00+00:00', $customer->toArray()['lastOrderDate']);
        static::assertSame($ids->get('shoes'), $customer->favouriteCategoryId, 'highest quantity');
        static::assertSame('shoes', $customer->favouriteCategoryName);

        static::assertEquals(new CustomerAggregates(), $aggregates[$withoutOrders]);

        [$otherChannel] = array_values(array_diff($this->salesChannelIds(2), [TestDefaults::SALES_CHANNEL]));
        static::assertSame(0, $loader->load([$customerId], [$otherChannel])[$customerId]->orderCount, 'orders of other channels do not count');
    }

    private function order(string $customerId, float $total, float $currencyFactor, string $date, string $productId, int $quantity): string
    {
        $orderId = Uuid::randomHex();
        $context = Context::createDefaultContext();
        /** @var array{array{deepLinkCode: string, orderCustomer: array<string, mixed>}&array<string, mixed>} $data */
        $data = $this->getOrderData($orderId, $context, $customerId);
        $data[0]['deepLinkCode'] = Uuid::randomHex();
        if ($this->db()->fetchOne('SELECT 1 FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]) !== false) {
            unset($data[0]['orderCustomer']['customer']);
            $data[0]['orderCustomer']['customerId'] = $customerId;
        }
        $this->repo('order')->create($data, $context);

        $this->db()->executeStatement(
            "UPDATE `order` SET `price` = JSON_SET(`price`, '$.totalPrice', ?), `currency_factor` = ?, `order_date_time` = ? WHERE `id` = ?",
            [$total, $currencyFactor, $date, Uuid::fromHexToBytes($orderId)],
        );
        $this->db()->executeStatement(
            'UPDATE `order_line_item` SET `product_id` = ?, `product_version_id` = UNHEX(?), `quantity` = ? WHERE `order_id` = ?',
            [Uuid::fromHexToBytes($productId), '0fa91ce3e96a4bc2be4bd9ce752c3425', $quantity, Uuid::fromHexToBytes($orderId)],
        );

        return $orderId;
    }
}
