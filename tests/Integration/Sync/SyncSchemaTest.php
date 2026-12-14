<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingDefinition;
use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingEntity;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\SourceType;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Mvx\ActiveCampaign\Mapping\MailingList\Entity\ListMappingDefinition;
use Mvx\ActiveCampaign\Mapping\MailingList\Entity\ListMappingEntity;
use Mvx\ActiveCampaign\Mapping\MailingList\ListAudience;
use Mvx\ActiveCampaign\Mapping\Tag\Entity\TagRuleDefinition;
use Mvx\ActiveCampaign\Mapping\Tag\Entity\TagRuleEntity;
use Mvx\ActiveCampaign\Mapping\Tag\TagAction;
use Mvx\ActiveCampaign\Mapping\Validation\MappingWriteValidator;
use Mvx\ActiveCampaign\Migration\Migration1797292800CreateSyncTables;
use Mvx\ActiveCampaign\Sync\State\Entity\SyncStateDefinition;
use Mvx\ActiveCampaign\Sync\State\Entity\SyncStateEntity;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Sync\State\Validation\SyncStateWriteValidator;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\SalesChannelApiTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;

#[CoversClass(Migration1797292800CreateSyncTables::class)]
#[CoversClass(SyncStateDefinition::class)]
#[CoversClass(FieldMappingDefinition::class)]
#[CoversClass(ListMappingDefinition::class)]
#[CoversClass(TagRuleDefinition::class)]
#[CoversClass(SyncStateWriteValidator::class)]
#[CoversClass(MappingWriteValidator::class)]
final class SyncSchemaTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SalesChannelApiTestBehaviour;
    use SyncTestBehaviour;

    private const TABLES = ['activecampaign_sync_state', 'activecampaign_field_mapping', 'activecampaign_list_mapping', 'activecampaign_tag_rule'];

    public function testUniquenessIsEnforcedByTheDatabase(): void
    {
        $connectionId = $this->newConnection();
        $customerId = $this->newCustomerId();
        $row = [
            'connection_id' => Uuid::fromHexToBytes($connectionId),
            'entity_name' => SyncEntity::Customer->value,
            'entity_id' => Uuid::fromHexToBytes($customerId),
            'customer_id' => Uuid::fromHexToBytes($customerId),
            'remote_type' => RemoteType::Contact->value,
            'created_at' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ];
        $this->db()->insert('activecampaign_sync_state', ['id' => Uuid::randomBytes()] + $row);
        // Another remote type of the same record is a separate row.
        $this->db()->insert('activecampaign_sync_state', ['id' => Uuid::randomBytes(), 'remote_type' => RemoteType::EcomCustomer->value] + $row);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->db()->insert('activecampaign_sync_state', ['id' => Uuid::randomBytes()] + $row);
    }

    public function testSyncStateIsReadAndWrittenThroughTheDal(): void
    {
        $connectionId = $this->newConnection();
        $customerId = $this->newCustomerId();
        $id = Uuid::randomHex();
        $repository = $this->repo(SyncStateDefinition::ENTITY_NAME);

        Context::createDefaultContext()->scope(Context::SYSTEM_SCOPE, fn (Context $context) => $repository->create([[
            'id' => $id,
            'connectionId' => $connectionId,
            'entityName' => SyncEntity::Customer->value,
            'entityId' => $customerId,
            'customerId' => $customerId,
            'remoteType' => RemoteType::Contact->value,
            'remoteId' => '17',
            'remoteRefs' => ['lists' => ['3' => 1]],
            'status' => SyncStatus::Synced->value,
            'payloadHash' => str_repeat('a', 64),
        ]], $context));

        $criteria = (new Criteria([$id]))->addAssociation('customer')->addAssociation('connection');
        $state = $repository->search($criteria, Context::createDefaultContext())->getEntities()->first();

        static::assertInstanceOf(SyncStateEntity::class, $state);
        static::assertSame(SyncEntity::Customer, $state->getEntity());
        static::assertSame(RemoteType::Contact, $state->getRemoteType());
        static::assertSame(SyncStatus::Synced, $state->getStatus());
        static::assertSame(['lists' => ['3' => 1]], $state->getRemoteRefs());
        static::assertSame($customerId, $state->getCustomer()?->getId());
        static::assertSame($connectionId, $state->getConnection()?->getId());
    }

    public function testSyncStateIsWriteProtectedForUsers(): void
    {
        $connectionId = $this->newConnection();
        $customerId = $this->newCustomerId();

        $this->expectExceptionMessageMatches('/write-protected/i');
        Context::createDefaultContext()->scope(Context::USER_SCOPE, fn (Context $context) => $this->repo(SyncStateDefinition::ENTITY_NAME)->create([[
            'connectionId' => $connectionId,
            'entityName' => SyncEntity::Customer->value,
            'entityId' => $customerId,
            'customerId' => $customerId,
            'remoteType' => RemoteType::Contact->value,
        ]], $context));
    }

    public function testSyncStateForeignKeyMustMatchTheEntity(): void
    {
        $connectionId = $this->newConnection();
        $customerId = $this->newCustomerId();

        $this->expectExceptionMessageMatches('/must hold the entity id/');
        Context::createDefaultContext()->scope(Context::SYSTEM_SCOPE, fn (Context $context) => $this->repo(SyncStateDefinition::ENTITY_NAME)->create([[
            'connectionId' => $connectionId,
            'entityName' => SyncEntity::Customer->value,
            'entityId' => Uuid::randomHex(),
            'customerId' => $customerId,
            'remoteType' => RemoteType::Contact->value,
        ]], $context));
    }

    public function testMappingsAreReadAndWrittenThroughTheDal(): void
    {
        [$salesChannelId] = $this->salesChannelIds(1);
        $connectionId = $this->newConnection([$salesChannelId]);
        $ruleId = $this->newRuleId();
        $context = Context::createDefaultContext();
        $ids = ['field' => Uuid::randomHex(), 'list' => Uuid::randomHex(), 'tag' => Uuid::randomHex()];

        $this->repo(FieldMappingDefinition::ENTITY_NAME)->create([[
            'id' => $ids['field'],
            'connectionId' => $connectionId,
            'targetObject' => TargetObject::Contact->value,
            'targetField' => 'field:12',
            'sourceType' => SourceType::CustomField->value,
            'sourcePath' => 'customer.customFields.loyalty',
            'transformations' => [['type' => 'dateFormat', 'options' => ['format' => 'Y-m-d']]],
            'direction' => MappingDirection::Both->value,
        ]], $context);
        $this->repo(ListMappingDefinition::ENTITY_NAME)->create([[
            'id' => $ids['list'],
            'connectionId' => $connectionId,
            'audience' => ListAudience::Newsletter->value,
            'salesChannelId' => $salesChannelId,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
            'listId' => '3',
        ]], $context);
        $this->repo(TagRuleDefinition::ENTITY_NAME)->create([[
            'id' => $ids['tag'],
            'connectionId' => $connectionId,
            'ruleId' => $ruleId,
            'tagName' => 'VIP',
            'action' => TagAction::Remove->value,
        ]], $context);

        $field = $this->repo(FieldMappingDefinition::ENTITY_NAME)->search(new Criteria([$ids['field']]), $context)->getEntities()->first();
        static::assertInstanceOf(FieldMappingEntity::class, $field);
        static::assertSame(TargetObject::Contact, $field->getTargetObject());
        static::assertSame(SourceType::CustomField, $field->getSourceType());
        static::assertSame(MappingDirection::Both, $field->getDirection());
        static::assertSame([['type' => 'dateFormat', 'options' => ['format' => 'Y-m-d']]], $field->getTransformations());
        static::assertTrue($field->isActive());

        $list = $this->repo(ListMappingDefinition::ENTITY_NAME)->search(new Criteria([$ids['list']]), $context)->getEntities()->first();
        static::assertInstanceOf(ListMappingEntity::class, $list);
        static::assertSame(ListAudience::Newsletter, $list->getAudience());
        static::assertSame($salesChannelId, $list->getSalesChannelId());

        $tag = $this->repo(TagRuleDefinition::ENTITY_NAME)->search(new Criteria([$ids['tag']]), $context)->getEntities()->first();
        static::assertInstanceOf(TagRuleEntity::class, $tag);
        static::assertSame(TagAction::Remove, $tag->getAction());
        static::assertSame($ruleId, $tag->getRuleId());

        // One target field has exactly one source.
        $this->expectException(\Throwable::class);
        $this->repo(FieldMappingDefinition::ENTITY_NAME)->create([[
            'connectionId' => $connectionId,
            'targetObject' => TargetObject::Contact->value,
            'targetField' => 'field:12',
            'sourceType' => SourceType::Field->value,
        ]], $context);
    }

    public function testInvalidMappingValuesAreRejected(): void
    {
        $this->expectExceptionMessageMatches('/Unknown value.*Transformations must be a list/s');
        $this->repo(FieldMappingDefinition::ENTITY_NAME)->create([[
            'connectionId' => $this->newConnection(),
            'targetObject' => 'invoice',
            'targetField' => 'firstName',
            'sourceType' => SourceType::Field->value,
            'transformations' => ['type' => 'upper'],
        ]], Context::createDefaultContext());
    }

    public function testListMappingSalesChannelMustBelongToTheConnection(): void
    {
        [$salesChannelId] = $this->salesChannelIds(1);

        $this->expectExceptionMessageMatches('/not assigned to the connection/');
        $this->repo(ListMappingDefinition::ENTITY_NAME)->create([[
            'connectionId' => $this->newConnection(),
            'salesChannelId' => $salesChannelId,
            'listId' => '3',
        ]], Context::createDefaultContext());
    }

    public function testDeletingAConnectionOrReferencedRecordRemovesMappings(): void
    {
        $salesChannelId = $this->newSalesChannel();
        $connectionId = $this->newConnection([$salesChannelId]);
        $ruleId = $this->newRuleId();
        $customerGroupId = Uuid::randomHex();
        $context = Context::createDefaultContext();
        $this->repo('customer_group')->create([['id' => $customerGroupId, 'name' => 'AC group']], $context);

        $this->repo(ListMappingDefinition::ENTITY_NAME)->create([
            ['connectionId' => $connectionId, 'salesChannelId' => $salesChannelId, 'listId' => '1'],
            ['connectionId' => $connectionId, 'customerGroupId' => $customerGroupId, 'listId' => '2'],
            ['connectionId' => $connectionId, 'listId' => '3'],
        ], $context);
        $this->repo(TagRuleDefinition::ENTITY_NAME)->create([['connectionId' => $connectionId, 'ruleId' => $ruleId, 'tagName' => 'VIP']], $context);
        $this->repo(FieldMappingDefinition::ENTITY_NAME)->create([[
            'connectionId' => $connectionId, 'targetObject' => 'contact', 'targetField' => 'firstName', 'sourceType' => 'field', 'sourcePath' => 'customer.firstName',
        ]], $context);

        $this->repo('sales_channel')->delete([['id' => $salesChannelId]], $context);
        $this->repo('customer_group')->delete([['id' => $customerGroupId]], $context);
        $this->repo('rule')->delete([['id' => $ruleId]], $context);
        static::assertSame(['3'], $this->db()->fetchFirstColumn('SELECT `list_id` FROM `activecampaign_list_mapping`'));
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_tag_rule`'));

        $this->repo('activecampaign_connection')->delete([['id' => $connectionId]], $context);
        foreach (self::TABLES as $table) {
            static::assertSame(0, $this->countRows(\sprintf('SELECT COUNT(*) FROM `%s`', $table)), $table);
        }
    }

    private function newRuleId(): string
    {
        $id = Uuid::randomHex();
        $this->repo('rule')->create([['id' => $id, 'name' => 'AC rule', 'priority' => 1]], Context::createDefaultContext());

        return $id;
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
}
