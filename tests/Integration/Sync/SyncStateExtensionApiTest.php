<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync;

use Mvx\ActiveCampaign\Sync\State\Extension\CustomerSyncStateExtension;
use Mvx\ActiveCampaign\Sync\State\Extension\OrderSyncStateExtension;
use Mvx\ActiveCampaign\Sync\State\Extension\SyncStateExtension;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Test\Integration\Traits\OrderFixture;

/**
 * The association activeCampaignSyncStates of customers and orders through the Admin API.
 */
#[CoversClass(SyncStateExtension::class)]
#[CoversClass(CustomerSyncStateExtension::class)]
#[CoversClass(OrderSyncStateExtension::class)]
final class SyncStateExtensionApiTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    public function testCustomerSearchAndDetailContainTheSyncState(): void
    {
        $connectionId = $this->newConnection();
        $customerId = $this->newCustomerId();
        $this->store()->markSynced($this->key(SyncEntity::Customer, $customerId, $connectionId), '17', [], str_repeat('a', 64), new \DateTimeImmutable());

        $search = $this->request('POST', '/api/search/customer', [
            'ids' => [$customerId],
            'associations' => [SyncStateExtension::PROPERTY_NAME => []],
        ]);
        $this->assertSyncState(self::first($search), $connectionId, '17', 'contact');

        $detail = $this->request('GET', '/api/customer/' . $customerId, [
            'associations' => [SyncStateExtension::PROPERTY_NAME => ['limit' => 10]],
        ]);
        $this->assertSyncState($detail['data'] ?? null, $connectionId, '17', 'contact');
    }

    public function testOrderSearchContainsTheSyncState(): void
    {
        $connectionId = $this->newConnection();
        $orderId = $this->newOrderId();
        $this->store()->markSynced($this->key(SyncEntity::Order, $orderId, $connectionId, RemoteType::EcomOrder), '42', [], str_repeat('a', 64), new \DateTimeImmutable());

        $search = $this->request('POST', '/api/search/order', [
            'ids' => [$orderId],
            'associations' => [SyncStateExtension::PROPERTY_NAME => []],
        ]);
        $this->assertSyncState(self::first($search), $connectionId, '42', 'ecom_order');
    }

    public function testSyncStateCannotBeWrittenThroughTheApi(): void
    {
        $customerId = $this->newCustomerId();

        $browser = $this->getBrowser();
        $browser->request('POST', '/api/activecampaign-sync-state', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'connectionId' => $this->newConnection(),
            'entityName' => 'customer',
            'entityId' => $customerId,
            'customerId' => $customerId,
            'remoteType' => 'contact',
        ], \JSON_THROW_ON_ERROR));

        static::assertGreaterThanOrEqual(400, $browser->getResponse()->getStatusCode());
        static::assertSame(0, $this->stateRows(SyncEntity::Customer, $customerId));
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function first(array $body): mixed
    {
        $data = $body['data'] ?? null;
        static::assertIsArray($data);

        return $data[0] ?? null;
    }

    private function assertSyncState(mixed $entity, string $connectionId, string $remoteId, string $remoteType): void
    {
        static::assertIsArray($entity);
        $extensions = $entity['extensions'] ?? null;
        static::assertIsArray($extensions);
        $states = $extensions[SyncStateExtension::PROPERTY_NAME] ?? null;
        static::assertIsArray($states);
        static::assertCount(1, $states);
        $state = $states[0] ?? null;
        static::assertIsArray($state);
        static::assertSame($connectionId, $state['connectionId'] ?? null);
        static::assertSame($remoteId, $state['remoteId'] ?? null);
        static::assertSame($remoteType, $state['remoteType'] ?? null);
        static::assertSame('synced', $state['status'] ?? null);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $uri, array $data): array
    {
        $browser = $this->getBrowser();
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($method === 'GET') {
            $browser->request($method, $uri, $data, [], $server);
        } else {
            $browser->request($method, $uri, [], [], $server, json_encode($data, \JSON_THROW_ON_ERROR));
        }
        static::assertSame(200, $browser->getResponse()->getStatusCode(), substr((string) $browser->getResponse()->getContent(), 0, 500));

        $body = json_decode((string) $browser->getResponse()->getContent(), true);
        static::assertIsArray($body);

        /** @var array<string, mixed> $body */
        return $body;
    }
}
