<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Lifecycle;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\MessengerQueueCleaner;
use Mvx\ActiveCampaign\MvxActiveCampaign;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Queue\SyncContactMessage;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Migration\MigrationCollection;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\KernelPluginCollection;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

#[CoversClass(MessengerQueueCleaner::class)]
final class MessengerQueueCleanerTest extends TestCase
{
    use IntegrationTestBehaviour;

    public function testRemovesThePluginQueuesAndItsFailedMessagesOnly(): void
    {
        $connection = static::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $serializer = static::getContainer()->get('messenger.transport.symfony_serializer');
        static::assertInstanceOf(SerializerInterface::class, $serializer);

        $message = new SyncContactMessage('0190a1b2c3d4e5f60718293a4b5c6d7e', SyncEntity::Customer, ['0190a1b2c3d4e5f60718293a4b5c6d7f']);
        $json = $serializer->encode(new Envelope($message));
        $php = (new PhpSerializer())->encode(new Envelope($message));
        $foreign = $serializer->encode(new Envelope(new \stdClass()));

        $this->insert($connection, QueueName::LIVE, $json);
        $this->insert($connection, QueueName::BULK, $json);
        $this->insert($connection, 'failed', $json);
        $this->insert($connection, 'failed', $php);
        $this->insert($connection, 'failed', $foreign);
        $this->insert($connection, 'async', $json);

        (new MessengerQueueCleaner($connection))->clean($this->uninstallContext());

        $rows = $connection->fetchAllAssociative('SELECT `queue_name`, `headers` FROM `messenger_messages` WHERE `available_at` = :marker ORDER BY `queue_name`', ['marker' => '2001-01-01 00:00:00']);
        static::assertSame(['async', 'failed'], array_column($rows, 'queue_name'), 'core queues and foreign failed messages are kept');
        $headers = $rows[1]['headers'] ?? null;
        static::assertIsString($headers);
        static::assertStringContainsString('stdClass', $headers);
    }

    /**
     * @param array<string, mixed> $encoded
     */
    private function insert(Connection $connection, string $queue, array $encoded): void
    {
        $connection->insert('messenger_messages', [
            'body' => $encoded['body'] ?? '',
            'headers' => json_encode($encoded['headers'] ?? [], \JSON_THROW_ON_ERROR),
            'queue_name' => $queue,
            'created_at' => '2001-01-01 00:00:00',
            'available_at' => '2001-01-01 00:00:00',
        ]);
    }

    private function uninstallContext(): UninstallContext
    {
        $plugins = static::getContainer()->get(KernelPluginCollection::class);
        static::assertInstanceOf(KernelPluginCollection::class, $plugins);
        $plugin = $plugins->get(MvxActiveCampaign::class);
        static::assertInstanceOf(MvxActiveCampaign::class, $plugin);

        return new UninstallContext($plugin, Context::createDefaultContext(), '6.7.0.0', '0.5.0', $this->createStub(MigrationCollection::class), false);
    }
}
