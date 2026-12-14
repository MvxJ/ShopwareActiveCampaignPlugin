<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Ecom;

use Mvx\ActiveCampaign\Ecom\Customer\EcomCustomerWriter;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EcomCustomerWriter::class)]
final class EcomCustomerWriterTest extends TestCase
{
    private const CUSTOMER_ID = '0190a1b2c3d4e5f60718293a4b5c6d7e';

    private ApiTestEnvironment $api;

    protected function setUp(): void
    {
        $this->api = new ApiTestEnvironment();
    }

    public function testNewCustomerIsLookedUpByExternalIdBeforeItIsCreated(): void
    {
        $this->api->queue(self::page([]), self::customer(41));
        static::assertSame('41', $this->write(null)->remoteId);
        static::assertSame(['GET ecomCustomers', 'POST ecomCustomers'], $this->calls());
        static::assertSame(['ecomCustomer' => ['connectionid' => '7', 'externalid' => self::CUSTOMER_ID, 'email' => 'anna@example.com', 'acceptsMarketing' => '1']], $this->api->requestBody(1));

        // repeated after a lost response: found by the external id, no second customer
        $this->api->requests = [];
        $this->api->queue(self::page([self::customerData(41)]), self::customer(41));
        static::assertSame('41', $this->write(null)->remoteId);
        static::assertSame(['GET ecomCustomers', 'PUT ecomCustomers/41'], $this->calls());
    }

    public function testKnownCustomerIsUpdatedAndRecreatedAfterA404(): void
    {
        $this->api->queue(self::customer(41));
        static::assertSame('41', $this->write('41')->remoteId);
        static::assertSame(['PUT ecomCustomers/41'], $this->calls());

        $this->api->requests = [];
        $this->api->queue(ApiTestEnvironment::json(['message' => 'No Result found'], 404), self::page([]), self::customer(42));
        static::assertSame('42', $this->write('41')->remoteId);
        static::assertSame(['PUT ecomCustomers/41', 'GET ecomCustomers', 'POST ecomCustomers'], $this->calls());
    }

    public function testTakenAddressAdoptsTheExistingCustomer(): void
    {
        $this->api->queue(
            self::page([]),
            ApiTestEnvironment::json(['errors' => [['title' => 'The email address already exists', 'code' => 'duplicate']]], 422),
            self::page([self::customerData(40, 'other-guest-id')]),
        );

        static::assertSame('40', $this->write(null)->remoteId);
        static::assertSame(['GET ecomCustomers', 'POST ecomCustomers', 'GET ecomCustomers'], $this->calls());
    }

    private function write(?string $remoteId): \Mvx\ActiveCampaign\Sync\Engine\WriteResult
    {
        $key = new SyncStateKey(SyncEntity::Customer, self::CUSTOMER_ID, '1190a1b2c3d4e5f60718293a4b5c6d7e', RemoteType::EcomCustomer);
        $state = $remoteId === null ? null : new SyncStateRecord('a0', SyncEntity::Customer, self::CUSTOMER_ID, $key->connectionId, RemoteType::EcomCustomer, $remoteId, [], 'h', null, SyncStatus::Synced, 0, null, null, null, null);

        return (new EcomCustomerWriter())->write($this->api->client(), $key, [
            'connectionid' => 7,
            'externalid' => self::CUSTOMER_ID,
            'email' => 'anna@example.com',
            'acceptsMarketing' => true,
        ], $state);
    }

    /**
     * @return list<string>
     */
    private function calls(): array
    {
        return array_map(
            static fn (array $request): string => $request['method'] . ' ' . preg_replace('#^/api/3/#', '', (string) parse_url($request['url'], \PHP_URL_PATH)),
            $this->api->requests,
        );
    }

    /**
     * @return array<string, string>
     */
    private static function customerData(int $id, string $externalId = self::CUSTOMER_ID): array
    {
        return ['id' => (string) $id, 'connectionid' => '7', 'externalid' => $externalId, 'email' => 'anna@example.com', 'acceptsMarketing' => '1'];
    }

    private static function customer(int $id): \Symfony\Component\HttpClient\Response\MockResponse
    {
        return ApiTestEnvironment::json(['ecomCustomer' => self::customerData($id)]);
    }

    /**
     * @param list<array<string, string>> $customers
     */
    private static function page(array $customers): \Symfony\Component\HttpClient\Response\MockResponse
    {
        return ApiTestEnvironment::json(['ecomCustomers' => $customers, 'meta' => ['total' => (string) \count($customers)]]);
    }
}
