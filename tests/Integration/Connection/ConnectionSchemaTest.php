<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Connection;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionCollection;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionSalesChannelDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionStatus;
use Mvx\ActiveCampaign\Migration\Migration1797206400CreateConnectionTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\SalesChannelApiTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;

#[CoversClass(Migration1797206400CreateConnectionTables::class)]
#[CoversClass(ConnectionDefinition::class)]
#[CoversClass(ConnectionSalesChannelDefinition::class)]
#[CoversClass(ConnectionEntity::class)]
final class ConnectionSchemaTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;
    use SalesChannelApiTestBehaviour;

    public function testMigrationCreatedBothTables(): void
    {
        static::assertNotFalse($this->db()->fetchOne("SHOW TABLES LIKE 'activecampaign_connection'"));
        static::assertNotFalse($this->db()->fetchOne("SHOW TABLES LIKE 'activecampaign_connection_sales_channel'"));
    }

    public function testSalesChannelBelongsToAtMostOneConnection(): void
    {
        [$salesChannelId] = $this->salesChannelIds(1);
        $first = $this->insertConnection();
        $second = $this->insertConnection();

        $this->assign($first, $salesChannelId);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->assign($second, $salesChannelId);
    }

    public function testDeletingConnectionOrSalesChannelRemovesTheAssignment(): void
    {
        [$otherId] = $this->salesChannelIds(1);
        $salesChannelId = $this->newSalesChannel();
        $connection = $this->insertConnection();
        $this->assign($connection, $salesChannelId);
        $this->assign($connection, $otherId);

        $salesChannelRepository = static::getContainer()->get('sales_channel.repository');
        static::assertInstanceOf(EntityRepository::class, $salesChannelRepository);
        $salesChannelRepository->delete([['id' => $salesChannelId]], Context::createDefaultContext());
        static::assertSame(1, $this->assignments($connection));

        $this->repository()->delete([['id' => $connection]], Context::createDefaultContext());
        static::assertSame(0, $this->assignments($connection));
    }

    public function testDalReadsConnectionWithSalesChannels(): void
    {
        [$salesChannelId] = $this->salesChannelIds(1);
        $id = $this->insertConnection();
        $this->assign($id, $salesChannelId);

        $criteria = (new Criteria([$id]))->addAssociation('salesChannels');
        $connection = $this->repository()->search($criteria, Context::createDefaultContext())->getEntities()->first();

        static::assertInstanceOf(ConnectionEntity::class, $connection);
        static::assertSame('https://x.api-us1.com', $connection->getApiUrl());
        static::assertSame(ConnectionStatus::Untested, $connection->getStatus());
        static::assertSame([$salesChannelId], array_values($connection->getSalesChannels()?->getIds() ?? []));
    }

    public function testVerifiedFieldsAreWriteProtected(): void
    {
        $id = $this->insertConnection();
        $context = Context::createDefaultContext();

        $this->repository()->update([['id' => $id, 'name' => 'Renamed', 'active' => false]], $context);
        static::assertSame('Renamed', $this->connectionRow($id)['name']);

        $this->expectExceptionMessageMatches('/write-protected/i');
        $context->scope(Context::USER_SCOPE, fn (Context $userContext) => $this->repository()->update(
            [['id' => $id, 'apiUrl' => 'https://evil.api-us1.com', 'status' => 'ok']],
            $userContext,
        ));
    }

    public function testUnknownDoubleOptInModeIsRejected(): void
    {
        $id = $this->insertConnection();

        $this->expectExceptionMessageMatches('/Unknown double opt-in mode/');
        $this->repository()->update([['id' => $id, 'doubleOptInMode' => 'sometimes']], Context::createDefaultContext());
    }

    private function newSalesChannel(): string
    {
        $salesChannel = $this->createSalesChannel(['domains' => [[
            'languageId' => Defaults::LANGUAGE_SYSTEM,
            'currencyId' => Defaults::CURRENCY,
            'snippetSetId' => $this->getSnippetSetIdForLocale('en-GB'),
            'url' => 'http://activecampaign-' . Uuid::randomHex() . '.test',
        ]]]);
        static::assertIsString($salesChannel['id']);

        return $salesChannel['id'];
    }

    private function insertConnection(): string
    {
        $id = Uuid::randomHex();
        Context::createDefaultContext()->scope(Context::SYSTEM_SCOPE, fn (Context $context) => $this->repository()->create(
            [['id' => $id, 'name' => 'Schema test', 'apiUrl' => 'https://x.api-us1.com']],
            $context,
        ));

        return $id;
    }

    private function assign(string $connectionId, string $salesChannelId): void
    {
        $this->db()->insert('activecampaign_connection_sales_channel', [
            'connection_id' => Uuid::fromHexToBytes($connectionId),
            'sales_channel_id' => Uuid::fromHexToBytes($salesChannelId),
        ]);
    }

    private function assignments(string $connectionId): int
    {
        return $this->countRows(
            'SELECT COUNT(*) FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = ?',
            [Uuid::fromHexToBytes($connectionId)],
        );
    }

    /**
     * @return EntityRepository<ConnectionCollection>
     */
    private function repository(): EntityRepository
    {
        $repository = static::getContainer()->get('activecampaign_connection.repository');
        static::assertInstanceOf(EntityRepository::class, $repository);

        /** @var EntityRepository<ConnectionCollection> $repository */
        return $repository;
    }
}
