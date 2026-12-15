<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync\Engine;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Contact\Tag\Change\TagRecheckTask;
use Mvx\ActiveCampaign\Coupon\Pool\CouponPoolTask;
use Mvx\ActiveCampaign\Ecom\Cart\CartScanTask;
use Mvx\ActiveCampaign\Ecom\Cart\SyncCartHandler;
use Mvx\ActiveCampaign\Ecom\Cart\SyncCartMessage;
use Mvx\ActiveCampaign\Ecom\Delete\DeleteEcomRecordHandler;
use Mvx\ActiveCampaign\Ecom\Delete\DeleteEcomRecordMessage;
use Mvx\ActiveCampaign\Health\HealthCheckTask;
use Mvx\ActiveCampaign\Report\RefreshReportHandler;
use Mvx\ActiveCampaign\Report\RefreshReportMessage;
use Mvx\ActiveCampaign\Report\ReportSnapshotTask;
use Mvx\ActiveCampaign\Rule\Refresh\RefreshContactDataHandler;
use Mvx\ActiveCampaign\Rule\Refresh\RefreshContactDataMessage;
use Mvx\ActiveCampaign\Rule\Refresh\RuleDataPullHandler;
use Mvx\ActiveCampaign\Rule\Refresh\RuleDataPullMessage;
use Mvx\ActiveCampaign\Rule\Refresh\RuleDataRefreshTask;
use Mvx\ActiveCampaign\Sync\Engine\BulkImportStatusHandler;
use Mvx\ActiveCampaign\Sync\Engine\BulkSyncHandler;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataHandler;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataMessage;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\ActiveCampaignMessageInterface;
use Mvx\ActiveCampaign\Sync\Queue\BulkImportStatusMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkSyncMessage;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Queue\SyncContactMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\Queue\SyncEcomCustomerMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncOrderMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncProductMessage;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\Task\MetadataRefreshTask;
use Mvx\ActiveCampaign\Sync\Task\SyncPruneTask;
use Mvx\ActiveCampaign\Sync\Task\SyncRetryTask;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\Registry\TaskRegistry;
use Shopware\Core\Framework\Test\TestCaseBase\KernelTestBehaviour;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Handler\HandlersLocatorInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\SentStamp;

/**
 * Every plugin message goes to exactly one plugin transport (never also to async) and has a handler;
 * the scheduled tasks are registered.
 */
#[CoversClass(SyncDispatcher::class)]
final class QueueRoutingTest extends TestCase
{
    use EngineTestBehaviour;
    use KernelTestBehaviour;

    protected function setUp(): void
    {
        $this->resetQueues();
    }

    protected function tearDown(): void
    {
        $this->resetQueues();
    }

    /**
     * @return iterable<string, array{ActiveCampaignMessageInterface, string, class-string}>
     */
    public static function messages(): iterable
    {
        yield 'contact' => [new SyncContactMessage('c1', SyncEntity::Customer, ['a']), QueueName::LIVE, SyncRecordsHandler::class];
        yield 'ecom customer' => [new SyncEcomCustomerMessage('c1', SyncEntity::Customer, ['a']), QueueName::LIVE, SyncRecordsHandler::class];
        yield 'order' => [new SyncOrderMessage('c1', SyncEntity::Order, ['a']), QueueName::LIVE, SyncRecordsHandler::class];
        yield 'product' => [new SyncProductMessage('c1', SyncEntity::Product, ['a']), QueueName::LIVE, SyncRecordsHandler::class];
        yield 'cart' => [new SyncCartMessage('c1', ['a']), QueueName::LIVE, SyncCartHandler::class];
        yield 'e-commerce delete' => [new DeleteEcomRecordMessage('c1', DeleteEcomRecordMessage::ORDER, '5'), QueueName::LIVE, DeleteEcomRecordHandler::class];
        yield 'contact on the bulk lane' => [new SyncContactMessage('c1', SyncEntity::Customer, ['a'], Lane::Bulk), QueueName::BULK, SyncRecordsHandler::class];
        yield 'bulk' => [new BulkSyncMessage('c1', SyncEntity::Customer, RemoteType::Contact, ['a']), QueueName::BULK, BulkSyncHandler::class];
        yield 'bulk status' => [new BulkImportStatusMessage('c1', SyncEntity::Customer, RemoteType::Contact, '1', ['a' => 'h'], 0), QueueName::BULK, BulkImportStatusHandler::class];
        yield 'metadata' => [new RefreshMetadataMessage('c1'), QueueName::LIVE, RefreshMetadataHandler::class];
        yield 'rule data pull' => [new RuleDataPullMessage('c1'), QueueName::BULK, RuleDataPullHandler::class];
        yield 'report refresh' => [new RefreshReportMessage('c1'), QueueName::BULK, RefreshReportHandler::class];
        yield 'contact data refresh' => [new RefreshContactDataMessage('c1', 'c2'), QueueName::BULK, RefreshContactDataHandler::class];
    }

    #[DataProvider('messages')]
    public function testMessageGoesToExactlyOnePluginTransport(ActiveCampaignMessageInterface $message, string $transport, string $handler): void
    {
        // The bus reports every sender: only the plugin transport, not the core async transport.
        $envelope = $this->dispatcher()->dispatch($message);
        static::assertSame([$transport], array_map(static fn (SentStamp $stamp): ?string => $stamp->getSenderAlias(), $envelope->all(SentStamp::class)));

        $sent = $this->queued($transport);
        static::assertCount(1, $sent);
        static::assertEquals($message, $sent[0]->getMessage(), 'the message survives the transport serializer');
        foreach (array_diff(QueueName::ALL, [$transport]) as $other) {
            static::assertSame([], $this->queued($other));
        }

        if (!$message instanceof AbstractSyncRecordsMessage || $message->lane === Lane::Live) {
            // Also without SyncDispatcher (plain bus): routed by the routing overwrite.
            $bus = static::getContainer()->get('messenger.default_bus');
            static::assertInstanceOf(MessageBusInterface::class, $bus);
            static::assertSame([$transport], array_map(static fn (SentStamp $stamp): ?string => $stamp->getSenderAlias(), $bus->dispatch($message)->all(SentStamp::class)));
        }

        $locator = static::getContainer()->get('messenger.bus.default.messenger.handlers_locator');
        static::assertInstanceOf(HandlersLocatorInterface::class, $locator);
        $handlers = [...$locator->getHandlers(new Envelope($message))];
        static::assertCount(1, $handlers);
        static::assertStringStartsWith($handler . '::', $handlers[0]->getName());
    }

    public function testScheduledTasksAreRegistered(): void
    {
        $registry = static::getContainer()->get(TaskRegistry::class);
        static::assertInstanceOf(TaskRegistry::class, $registry);
        $registry->registerTasks();

        $connection = static::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $tasks = $connection->fetchAllKeyValue('SELECT `name`, `run_interval` FROM `scheduled_task` WHERE `name` LIKE \'mvx_active_campaign.%\' ORDER BY `name`');
        static::assertEquals([
            CartScanTask::getTaskName() => 300,
            HealthCheckTask::getTaskName() => 300,
            MetadataRefreshTask::getTaskName() => 3600,
            SyncPruneTask::getTaskName() => 86400,
            SyncRetryTask::getTaskName() => 300,
            TagRecheckTask::getTaskName() => 86400,
            RuleDataRefreshTask::getTaskName() => 3600,
            ReportSnapshotTask::getTaskName() => 21600,
            CouponPoolTask::getTaskName() => 900,
        ], $tasks);
    }
}
