<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync;

use Mvx\ActiveCampaign\Mapping\Field\FieldMappingProvider;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingRecord;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Mvx\ActiveCampaign\Mapping\MailingList\ListAudience;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\Mapping\Tag\TagAction;
use Mvx\ActiveCampaign\Mapping\Tag\TagRuleProvider;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Symfony\Contracts\Service\ResetInterface;

#[CoversClass(FieldMappingProvider::class)]
#[CoversClass(ListMappingResolver::class)]
#[CoversClass(TagRuleProvider::class)]
final class MappingProvidersTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    public function testFieldMappingsAreFilteredOrderedAndRefreshedAfterWrites(): void
    {
        $connectionId = $this->newConnection();
        $context = Context::createDefaultContext();
        $repository = $this->repo('activecampaign_field_mapping');
        $repository->create([
            ['connectionId' => $connectionId, 'targetObject' => 'contact', 'targetField' => 'lastName', 'sourceType' => 'field', 'sourcePath' => 'customer.lastName', 'position' => 2],
            ['connectionId' => $connectionId, 'targetObject' => 'contact', 'targetField' => 'firstName', 'sourceType' => 'field', 'sourcePath' => 'customer.firstName', 'position' => 1, 'direction' => 'both'],
            ['connectionId' => $connectionId, 'targetObject' => 'contact', 'targetField' => 'field:3', 'sourceType' => 'field', 'direction' => 'in'],
            ['connectionId' => $connectionId, 'targetObject' => 'contact', 'targetField' => 'phone', 'sourceType' => 'field', 'active' => false],
            ['connectionId' => $connectionId, 'targetObject' => 'ecom_customer', 'targetField' => 'acceptsMarketing', 'sourceType' => 'context'],
        ], $context);

        $provider = $this->service(FieldMappingProvider::class);
        static::assertSame(['firstName', 'lastName'], self::targets($provider->forConnection($connectionId, TargetObject::Contact, MappingDirection::Out)));
        static::assertSame(['field:3', 'firstName'], self::targets($provider->forConnection($connectionId, TargetObject::Contact, MappingDirection::In)));

        $repository->create([['connectionId' => $connectionId, 'targetObject' => 'contact', 'targetField' => 'email', 'sourceType' => 'field', 'position' => 0]], $context);
        static::assertSame(['email', 'firstName', 'lastName'], self::targets($provider->forConnection($connectionId, TargetObject::Contact, MappingDirection::Out)));
    }

    public function testListMappingsAreAdditiveWithTheDefaultListAsFallback(): void
    {
        [$salesChannelId] = $this->salesChannelIds(1);
        $connectionId = $this->newConnection([$salesChannelId]);
        Context::createDefaultContext()->scope(Context::SYSTEM_SCOPE, fn (Context $context) => $this->repo('activecampaign_connection')->update(
            [['id' => $connectionId, 'defaultListId' => '1']],
            $context,
        ));
        $resolver = $this->service(ListMappingResolver::class);
        static::assertSame(['1'], $resolver->listIdsFor($connectionId, ListAudience::Newsletter, $salesChannelId, null, null));

        $this->repo('activecampaign_list_mapping')->create([
            ['connectionId' => $connectionId, 'listId' => '2', 'audience' => 'newsletter', 'salesChannelId' => $salesChannelId],
            ['connectionId' => $connectionId, 'listId' => '3', 'languageId' => Defaults::LANGUAGE_SYSTEM],
            ['connectionId' => $connectionId, 'listId' => '4', 'audience' => 'customer'],
        ], Context::createDefaultContext());

        static::assertSame(['2', '3'], $resolver->listIdsFor($connectionId, ListAudience::Newsletter, $salesChannelId, Defaults::LANGUAGE_SYSTEM, null));
        static::assertSame(['4'], $resolver->listIdsFor($connectionId, ListAudience::Customer, $salesChannelId, Uuid::randomHex(), null));
        static::assertSame([], $resolver->listIdsFor($this->newConnection(), ListAudience::Customer, $salesChannelId, null, null), 'no rule and no default list');
    }

    public function testTagRulesOfAConnection(): void
    {
        $connectionId = $this->newConnection();
        $ruleId = Uuid::randomHex();
        $context = Context::createDefaultContext();
        $this->repo('rule')->create([['id' => $ruleId, 'name' => 'AC rule', 'priority' => 1]], $context);
        $this->repo('activecampaign_tag_rule')->create([
            ['connectionId' => $connectionId, 'ruleId' => $ruleId, 'tagName' => 'VIP', 'position' => 1],
            ['connectionId' => $connectionId, 'ruleId' => $ruleId, 'tagName' => 'Lead', 'action' => 'remove', 'position' => 0],
            ['connectionId' => $connectionId, 'ruleId' => $ruleId, 'tagName' => 'Off', 'active' => false],
        ], $context);

        $rules = $this->service(TagRuleProvider::class)->forConnection($connectionId);

        static::assertSame(['Lead', 'VIP'], array_map(static fn ($rule): string => $rule->tagName, $rules));
        static::assertSame(TagAction::Remove, $rules[0]->action);
        static::assertSame($ruleId, $rules[0]->ruleId);
    }

    /**
     * @template T of ResetInterface
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): ResetInterface
    {
        $service = static::getContainer()->get($id);
        static::assertInstanceOf($id, $service);
        $service->reset();

        return $service;
    }

    /**
     * @param list<FieldMappingRecord> $mappings
     *
     * @return list<string>
     */
    private static function targets(array $mappings): array
    {
        return array_map(static fn (FieldMappingRecord $mapping): string => $mapping->targetField, $mappings);
    }
}
