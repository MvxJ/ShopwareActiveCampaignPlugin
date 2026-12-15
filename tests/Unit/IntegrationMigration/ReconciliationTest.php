<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\IntegrationMigration;

use Mvx\ActiveCampaign\Api\Resource\Contact\Contact;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomConnection;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomCustomer;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrder;
use Mvx\ActiveCampaign\IntegrationMigration\Detect\IntegrationDetector;
use Mvx\ActiveCampaign\IntegrationMigration\Detect\KnownIntegrations;
use Mvx\ActiveCampaign\IntegrationMigration\Export\MigrationReportExporter;
use Mvx\ActiveCampaign\IntegrationMigration\Reconcile\ContactReconciler;
use Mvx\ActiveCampaign\IntegrationMigration\Reconcile\OrderMatcher;
use Mvx\ActiveCampaign\IntegrationMigration\Reconcile\ShopRecords;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItem;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationMode;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationPhase;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRun;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(KnownIntegrations::class)]
#[CoversClass(ContactReconciler::class)]
#[CoversClass(OrderMatcher::class)]
#[CoversClass(ShopRecords::class)]
#[CoversClass(MigrationReportExporter::class)]
#[CoversClass(MigrationPhase::class)]
#[CoversClass(MigrationRun::class)]
#[CoversClass(IntegrationDetector::class)]
final class ReconciliationTest extends TestCase
{
    private const ORDER_ID = '0190c0ffee0000000000000000000001';

    public function testKnownIntegrationsAreIdentifiedAndUnknownOnesAreOther(): void
    {
        static::assertSame('mothership', KnownIntegrations::identify(self::connection('mothership', 'My shop')));
        static::assertSame('automation_people', KnownIntegrations::identify(self::connection('custom', 'Automation People Sync')));
        static::assertSame(KnownIntegrations::OTHER, KnownIntegrations::identify(self::connection('custom', 'Shop')));
        static::assertSame('Other integration', KnownIntegrations::label(KnownIntegrations::OTHER));
    }

    public function testOnlyOurOwnDeepDataConnectionIsExcluded(): void
    {
        $connectionId = '0190c0ffee000000000000000000aaaa';
        static::assertTrue(IntegrationDetector::isOwn(self::connection('shopware', 'x', 5), $connectionId, '5'));
        static::assertTrue(IntegrationDetector::isOwn(self::connection('shopware', 'x', 6, $connectionId), $connectionId, null));
        static::assertFalse(IntegrationDetector::isOwn(self::connection('shopware', 'x', 6, 'other-shop'), $connectionId, '5'));
    }

    /**
     * @return iterable<string, array{string, string, string|null, bool}>
     */
    public static function fields(): iterable
    {
        yield 'last order date' => ['Last order date', 'MS_LAST_ORDER_DATE', 'aggregate.lastOrderDate', true];
        yield 'total spent by title' => ['Total spent', 'FIELD_7', 'aggregate.lifetimeValue', true];
        yield 'order count' => ['Number of orders', 'AP_ORDERS', 'aggregate.orderCount', true];
        yield 'cart url' => ['Abandoned cart URL', 'CART_URL', 'context.cartUrl', true];
        yield 'cart product: kept as it is' => ['Abandoned cart product', 'MS_CART_PRODUCT', null, true];
        yield 'named after an integration' => ['Mothership id', 'MOTHERSHIP_ID', null, true];
        yield 'unrelated' => ['Favourite colour', 'COLOUR', null, false];
    }

    #[DataProvider('fields')]
    public function testShopFieldsGetAProposedSource(string $title, string $perstag, ?string $source, bool $shop): void
    {
        $field = KnownIntegrations::field($title, $perstag);

        static::assertSame($source, $field['source']);
        static::assertSame($shop, $field['shop']);
    }

    public function testContactsAreMatchedByNormalisedAddress(): void
    {
        $items = ContactReconciler::contacts(
            [self::contact(1, ' Ann@Example.com '), self::contact(2, 'only@example.com'), self::contact(3, '')],
            ['ann@example.com' => [['id' => 'guest', 'guest' => true], ['id' => 'registered', 'guest' => false]]],
            ['ann@example.com' => [['id' => 'recipient', 'subscribed' => true]]],
        );

        static::assertCount(2, $items);
        static::assertSame([MigrationItem::MATCHED, 'ann@example.com', 'registered', '1'], [$items[0]->outcome, $items[0]->email, $items[0]->shopwareEntityId, $items[0]->remoteId]);
        static::assertSame(['customers' => 2, 'recipients' => 1], $items[0]->detail);
        static::assertSame(MigrationItem::AC_ONLY, $items[1]->outcome);
    }

    public function testAnOptOutInActiveCampaignAgainstAShopSubscriptionIsAConflict(): void
    {
        $conflicts = ContactReconciler::conflicts(
            [self::contact(1, 'SUB@example.com'), self::contact(2, 'unsub@example.com'), self::contact(3, 'unknown@example.com')],
            ['sub@example.com' => [['id' => 'a', 'subscribed' => true]], 'unsub@example.com' => [['id' => 'b', 'subscribed' => false]]],
        );

        static::assertSame(['sub@example.com'], $conflicts);
    }

    public function testEcomCustomersShareTheRemoteCustomerOfAnAddress(): void
    {
        $items = ContactReconciler::ecomCustomers(
            [new EcomCustomer(9, 3, 'ms-1', 'a@example.com', true), new EcomCustomer(10, 3, 'ms-2', 'b@example.com', false)],
            ['a@example.com' => [['id' => 'x', 'guest' => true], ['id' => 'y', 'guest' => false]]],
        );

        static::assertSame([MigrationItem::MATCHED, ['customerIds' => ['x', 'y'], 'legacyExternalId' => 'ms-1']], [$items[0]->outcome, $items[0]->detail]);
        static::assertSame(MigrationItem::AC_ONLY, $items[1]->outcome);
    }

    public function testOrdersAreMatchedByIdNumberOrOrderNumberField(): void
    {
        $shop = [
            ['id' => self::ORDER_ID, 'orderNumber' => '10001', 'email' => 'a@example.com'],
            ['id' => 'b2', 'orderNumber' => '10002', 'email' => 'b@example.com'],
            ['id' => 'c3', 'orderNumber' => '10003', 'email' => 'c@example.com'],
            ['id' => 'd4', 'orderNumber' => '10004', 'email' => 'd@example.com'],
            ['id' => 'd5', 'orderNumber' => '10004', 'email' => 'd@example.com'],
        ];
        $orders = [
            self::order(1, '0190c0ff-ee00-0000-0000-000000000001', 'A@example.com'),
            self::order(2, '10002', 'b@example.com'),
            self::order(3, 'wc_77', 'c@example.com', '10003'),
            self::order(4, '10004', 'd@example.com'),
            self::order(5, '10001', 'other@example.com'),
            self::order(6, 'unknown', 'x@example.com'),
        ];

        static::assertSame(['0190c0ff-ee00-0000-0000-000000000001', '10002', 'wc_77', '10003', '10004', '10001', 'unknown'], OrderMatcher::keys($orders));
        $items = OrderMatcher::match($orders, $shop);
        $summary = array_map(static fn (MigrationItem $item): array => [$item->outcome, $item->shopwareEntityId, $item->detail['matchedBy'] ?? null, $item->detail['reason'] ?? null], $items);

        static::assertSame([
            [MigrationItem::MATCHED, self::ORDER_ID, OrderMatcher::BY_ID, null],
            [MigrationItem::MATCHED, 'b2', OrderMatcher::BY_NUMBER, null],
            [MigrationItem::MATCHED, 'c3', OrderMatcher::BY_FIELD, null],
            [MigrationItem::CONFLICT, null, OrderMatcher::BY_NUMBER, OrderMatcher::REASON_AMBIGUOUS],
            [MigrationItem::CONFLICT, self::ORDER_ID, OrderMatcher::BY_NUMBER, OrderMatcher::REASON_EMAIL],
            [MigrationItem::AC_ONLY, null, null, null],
        ], $summary);
        static::assertSame('wc_77', $items[2]->detail['legacyExternalId']);
    }

    public function testCsvCellsCannotRunAsFormulas(): void
    {
        static::assertSame("\"'=1+1\",\"a\"\"b\",\"'-2\",\"\"\r\n", MigrationReportExporter::line(['=1+1', 'a"b', '-2', '']));
        static::assertSame(
            ['order', 'conflict', 'a@example.com', '10001', '5', '', 'email_mismatch', '{"legacyExternalId":"10001"}'],
            MigrationReportExporter::row(['kind' => 'order', 'outcome' => 'conflict', 'email' => 'a@example.com', 'orderNumber' => '10001', 'remoteId' => '5', 'detail' => ['reason' => 'email_mismatch', 'legacyExternalId' => '10001']]),
        );
    }

    public function testPhasesFollowTheMode(): void
    {
        static::assertSame(MigrationPhase::Customers, MigrationPhase::OptOuts->next(MigrationMode::Adopt));
        static::assertSame(MigrationPhase::Orders, MigrationPhase::OptOuts->next(MigrationMode::Parallel));
        static::assertSame(MigrationPhase::Fields, MigrationPhase::OptOuts->next(MigrationMode::ContactsOnly));
        static::assertNull(MigrationPhase::Summary->next(MigrationMode::Adopt));
        static::assertSame(MigrationPhase::ApplyItems, MigrationPhase::ApplyConnection->next(MigrationMode::Parallel));
        static::assertNull(MigrationPhase::ApplyFields->next(MigrationMode::Adopt));
    }

    public function testOnlyAReviewedDryRunOfTheLast24HoursCanBeApplied(): void
    {
        $now = new \DateTimeImmutable('2026-12-15 12:00:00');
        static::assertTrue(self::migrationRun(MigrationStatus::Reviewed, '2026-12-14 13:00:00')->canApply($now));
        static::assertFalse(self::migrationRun(MigrationStatus::Reviewed, '2026-12-14 11:00:00')->canApply($now));
        static::assertFalse(self::migrationRun(MigrationStatus::DryRun, null)->canApply($now));
        static::assertFalse(self::migrationRun(MigrationStatus::Done, '2026-12-15 11:00:00')->canApply($now));
        static::assertSame('reviewed', self::migrationRun(MigrationStatus::Reviewed, '2026-12-14 13:00:00')->toArray($now)['status']);
    }

    private static function migrationRun(MigrationStatus $status, ?string $reviewedAt): MigrationRun
    {
        return new MigrationRun('a', 'b', MigrationMode::Adopt, $status, null, [], [], [], [], 3, null, $reviewedAt === null ? null : new \DateTimeImmutable($reviewedAt), null, new \DateTimeImmutable('2026-12-14'), null);
    }

    private static function connection(string $service, string $name, int $id = 3, string $externalId = 'shop-1'): EcomConnection
    {
        return new EcomConnection($id, $service, $externalId, $name, 1, 0);
    }

    private static function contact(int $id, string $email): Contact
    {
        return new Contact($id, $email, null, null, null);
    }

    private static function order(int $id, string $externalId, string $email, ?string $orderNumber = null): EcomOrder
    {
        return new EcomOrder($id, $externalId, 3, 1, $email, 100, 'EUR', array_filter(['orderNumber' => $orderNumber]));
    }
}
