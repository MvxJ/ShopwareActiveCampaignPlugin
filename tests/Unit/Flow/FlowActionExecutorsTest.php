<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Flow;

use Mvx\ActiveCampaign\Api\Resource\ContactAutomation\ContactAutomationClient;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagIdStoreInterface;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagResolver;
use Mvx\ActiveCampaign\Flow\Execution\AutomationActionExecutor;
use Mvx\ActiveCampaign\Flow\Execution\FieldActionExecutor;
use Mvx\ActiveCampaign\Flow\Execution\ListActionExecutor;
use Mvx\ActiveCampaign\Flow\Execution\TagActionExecutor;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(TagActionExecutor::class)]
#[CoversClass(ListActionExecutor::class)]
#[CoversClass(AutomationActionExecutor::class)]
#[CoversClass(FieldActionExecutor::class)]
#[CoversClass(ContactAutomationClient::class)]
final class FlowActionExecutorsTest extends TestCase
{
    private const CONNECTION = '0191a0b0c0d0e0f00112233445566778';

    public function testAddTagCreatesMissingTagsAndToleratesDuplicates(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            ApiTestEnvironment::json(['tags' => [], 'meta' => ['total' => '0']]),
            ApiTestEnvironment::json(['tags' => [], 'meta' => ['total' => '0']]),
            ApiTestEnvironment::json(['tag' => ['id' => '11', 'tag' => 'vip', 'tagType' => 'contact']], 201),
            ApiTestEnvironment::json(['errors' => [['title' => 'duplicate']]], 422),
        );
        $store = self::store();

        $this->tags($store)->execute($env->client(), self::message(FlowActionType::AddTag, ['tags' => ['vip']]), static fn (): int => 501);

        static::assertSame(['contactTag' => ['contact' => 501, 'tag' => 11]], $env->requestBody(3));
        static::assertSame(11, $store->find(self::CONNECTION, 'vip'));
    }

    public function testRemoveTagNeverCreatesATag(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(ApiTestEnvironment::json(['tags' => [], 'meta' => ['total' => '0']]));

        $this->tags(self::store())->execute($env->client(), self::message(FlowActionType::RemoveTag, ['tags' => ['ghost']]), static fn (): int => self::fail('no contact needed'));

        static::assertCount(1, $env->requests);
        static::assertSame('GET', $env->requests[0]['method']);
    }

    public function testRemoveTagDeletesTheContactTag(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            ApiTestEnvironment::json(['contactTags' => [['id' => '90', 'tag' => '11'], ['id' => '91', 'tag' => '12']]]),
            ApiTestEnvironment::json([], 200),
        );
        $store = self::store();
        $store->save(self::CONNECTION, 11, 'vip');

        $this->tags($store)->execute($env->client(), self::message(FlowActionType::RemoveTag, ['tags' => ['VIP']]), static fn (): int => 501);

        static::assertSame(['GET', 'DELETE'], array_column($env->requests, 'method'));
        static::assertStringEndsWith('/contactTags/90', $env->requests[1]['url']);
    }

    public function testListStatus(): void
    {
        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json(['contactList' => ['id' => '5']]));
        $executor = new ListActionExecutor();

        $executor->execute($env->client(), self::message(FlowActionType::SubscribeList, ['listId' => '3']), static fn (): int => 501);
        $executor->execute($env->client(), self::message(FlowActionType::UnsubscribeList, ['listId' => '3']), static fn (): int => 501);

        static::assertSame(['contactList' => ['list' => 3, 'contact' => 501, 'status' => 1]], $env->requestBody(0));
        static::assertSame(['contactList' => ['list' => 3, 'contact' => 501, 'status' => 2]], $env->requestBody(1));
    }

    public function testAddAutomationChecksTheContactOnlyOnRetries(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(ApiTestEnvironment::json(['contactAutomation' => ['id' => '1']], 201));
        $executor = new AutomationActionExecutor();

        $executor->execute($env->client(), self::message(FlowActionType::AddAutomation, ['automationId' => '8']), static fn (): int => 501);
        static::assertSame(['contactAutomation' => ['contact' => 501, 'automation' => 8]], $env->requestBody(0));

        $env->queue(ApiTestEnvironment::json(['contactAutomations' => [['id' => '70', 'automation' => '8', 'status' => '1']]]));
        $executor->execute($env->client(), self::message(FlowActionType::AddAutomation, ['automationId' => '8'], 1), static fn (): int => 501);
        static::assertCount(2, $env->requests, 'a retry finds the contact already in the automation');
    }

    public function testRemoveAutomationDeletesEveryRunOfIt(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            ApiTestEnvironment::json(['contactAutomations' => [['id' => '70', 'automation' => '8', 'status' => '2'], ['id' => '71', 'automation' => '9'], ['id' => '72', 'automation' => '8', 'status' => '1']]]),
            ApiTestEnvironment::json([]),
            ApiTestEnvironment::json(['message' => 'No Result found'], 404),
        );

        (new AutomationActionExecutor())->execute($env->client(), self::message(FlowActionType::RemoveAutomation, ['automationId' => '8']), static fn (): int => 501);

        static::assertStringEndsWith('/contacts/501/contactAutomations', $env->requests[0]['url']);
        static::assertStringEndsWith('/contactAutomations/70', $env->requests[1]['url']);
        static::assertStringEndsWith('/contactAutomations/72', $env->requests[2]['url']);
    }

    public function testUpdateFieldSyncsOnlyTheField(): void
    {
        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json(['contact' => ['id' => '501', 'email' => 'ann@example.com']]));
        $executor = new FieldActionExecutor();

        $executor->execute($env->client(), self::message(FlowActionType::UpdateField, ['field' => 'field:12', 'value' => 'gold']), static fn (): int => self::fail('no lookup'));
        $executor->execute($env->client(), self::message(FlowActionType::UpdateField, ['field' => 'lastName', 'value' => 'Smith']), static fn (): int => 501);

        static::assertSame(['contact' => ['email' => 'ann@example.com', 'fieldValues' => [['field' => '12', 'value' => 'gold']]]], $env->requestBody(0));
        static::assertSame(['contact' => ['email' => 'ann@example.com', 'lastName' => 'Smith']], $env->requestBody(1));
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function message(FlowActionType $type, array $config, int $attempt = 0): FlowActionMessage
    {
        return new FlowActionMessage(self::CONNECTION, $type->value, 'ann@example.com', null, $config, 0, $attempt);
    }

    private function tags(TagIdStoreInterface $store): TagActionExecutor
    {
        return new TagActionExecutor(new TagResolver($store, new LockFactory(new InMemoryStore())), $store);
    }

    private static function store(): TagIdStoreInterface
    {
        return new class() implements TagIdStoreInterface {
            /** @var array<string, int> */
            private array $ids = [];

            public function find(string $connectionId, string $nameLower): ?int
            {
                return $this->ids[$connectionId . '|' . $nameLower] ?? null;
            }

            public function save(string $connectionId, int $tagId, string $name): void
            {
                $this->ids[$connectionId . '|' . mb_strtolower($name)] = $tagId;
            }

            public function forget(string $connectionId, string $nameLower): void
            {
                unset($this->ids[$connectionId . '|' . $nameLower]);
            }
        };
    }
}
