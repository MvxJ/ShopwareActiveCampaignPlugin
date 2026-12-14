<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync;

use Mvx\ActiveCampaign\Migration\Migration1797292800CreateSyncTables;
use Mvx\ActiveCampaign\Sync\State\Extension\SyncStateExtension;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;

/**
 * Deleting a synced record removes its sync state (database foreign keys); editing an order or a
 * product in a draft version never copies sync state into the draft.
 */
#[CoversClass(Migration1797292800CreateSyncTables::class)]
#[CoversClass(SyncStateExtension::class)]
final class SyncStateCascadeTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    public function testDeletingACustomerRemovesItsSyncState(): void
    {
        $connectionId = $this->newConnection();
        $customerId = $this->newCustomerId();
        $now = new \DateTimeImmutable();
        $this->store()->markPending($this->key(SyncEntity::Customer, $customerId, $connectionId), str_repeat('a', 64), $now);
        $this->store()->markPending($this->key(SyncEntity::Customer, $customerId, $connectionId, RemoteType::EcomCustomer), str_repeat('b', 64), $now);
        static::assertSame(2, $this->stateRows(SyncEntity::Customer, $customerId));

        $this->repo('customer')->delete([['id' => $customerId]], Context::createDefaultContext());

        static::assertSame(0, $this->stateRows(SyncEntity::Customer, $customerId));
    }

    public function testDeletingANewsletterRecipientOrProductRemovesItsSyncState(): void
    {
        $connectionId = $this->newConnection();
        $recipientId = $this->newNewsletterRecipientId();
        $productId = $this->newProductId();
        $now = new \DateTimeImmutable();
        $this->store()->markPending($this->key(SyncEntity::NewsletterRecipient, $recipientId, $connectionId), str_repeat('a', 64), $now);
        $this->store()->markPending($this->key(SyncEntity::Product, $productId, $connectionId, RemoteType::Product), str_repeat('a', 64), $now);

        $context = Context::createDefaultContext();
        $this->repo('newsletter_recipient')->delete([['id' => $recipientId]], $context);
        $this->repo('product')->delete([['id' => $productId]], $context);

        static::assertSame(0, $this->stateRows(SyncEntity::NewsletterRecipient, $recipientId));
        static::assertSame(0, $this->stateRows(SyncEntity::Product, $productId));
    }

    public function testOrderSyncStateReferencesTheLiveVersionAndSurvivesDraftEditing(): void
    {
        $connectionId = $this->newConnection();
        $orderId = $this->newOrderId();
        $key = $this->key(SyncEntity::Order, $orderId, $connectionId, RemoteType::EcomOrder);
        $this->store()->markSynced($key, '42', [], str_repeat('a', 64), new \DateTimeImmutable());

        static::assertSame(
            Defaults::LIVE_VERSION,
            $this->db()->fetchOne('SELECT LOWER(HEX(`order_version_id`)) FROM `activecampaign_sync_state` WHERE `order_id` = ?', [Uuid::fromHexToBytes($orderId)]),
        );

        // Editing an order in the administration works on a draft version that is merged afterwards.
        $context = Context::createDefaultContext();
        $versionId = $this->repo('order')->createVersion($orderId, $context);
        static::assertSame(1, $this->stateRows(SyncEntity::Order, $orderId), 'no copy for the draft version');
        static::assertSame(0, $this->countRows(
            'SELECT COUNT(*) FROM `activecampaign_sync_state` WHERE `order_version_id` = ?',
            [Uuid::fromHexToBytes($versionId)],
        ));

        $versionContext = $context->createWithVersionId($versionId);
        $this->repo('order')->update([['id' => $orderId, 'customerComment' => 'edited in a draft']], $versionContext);
        $this->repo('order')->merge($versionId, $context);

        $record = $this->store()->find($key);
        static::assertNotNull($record);
        static::assertSame('42', $record->remoteId);
        static::assertSame(1, $this->stateRows(SyncEntity::Order, $orderId));

        // A discarded draft does not touch the live row either.
        $discardedVersionId = $this->repo('order')->createVersion($orderId, $context);
        $this->repo('order')->delete([['id' => $orderId]], $context->createWithVersionId($discardedVersionId));
        static::assertSame(1, $this->stateRows(SyncEntity::Order, $orderId));

        $this->repo('order')->delete([['id' => $orderId]], $context);
        static::assertSame(0, $this->stateRows(SyncEntity::Order, $orderId));
    }

    public function testProductDraftVersionDoesNotCopySyncState(): void
    {
        $connectionId = $this->newConnection();
        $productId = $this->newProductId();
        $this->store()->markPending($this->key(SyncEntity::Product, $productId, $connectionId, RemoteType::Product), str_repeat('a', 64), new \DateTimeImmutable());

        $context = Context::createDefaultContext();
        $versionId = $this->repo('product')->createVersion($productId, $context);
        $this->repo('product')->update([['id' => $productId, 'stock' => 99]], $context->createWithVersionId($versionId));
        $this->repo('product')->merge($versionId, $context);

        static::assertSame(1, $this->stateRows(SyncEntity::Product, $productId));
    }

    public function testDeletingAConnectionRemovesItsSyncState(): void
    {
        $connectionId = $this->newConnection();
        $customerId = $this->newCustomerId();
        $this->store()->markPending($this->key(SyncEntity::Customer, $customerId, $connectionId), str_repeat('a', 64), new \DateTimeImmutable());

        $this->repo('activecampaign_connection')->delete([['id' => $connectionId]], Context::createDefaultContext());

        static::assertSame(0, $this->stateRows(SyncEntity::Customer, $customerId));
    }
}
