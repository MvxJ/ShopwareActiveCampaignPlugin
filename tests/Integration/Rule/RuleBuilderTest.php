<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Rule;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Contact\Tag\Rule\CustomerRuleEvaluator;
use Mvx\ActiveCampaign\Rule\Data\ActiveCampaignContactData;
use Mvx\ActiveCampaign\Rule\Data\ContactDataContextFactory;
use Mvx\ActiveCampaign\Rule\Data\RemoteContactDataLoader;
use Mvx\ActiveCampaign\Rule\Data\RuleUsageFlag;
use Mvx\ActiveCampaign\Rule\Refresh\ContactDataRefresher;
use Mvx\ActiveCampaign\Rule\Refresh\RefreshContactDataMessage;
use Mvx\ActiveCampaign\Rule\Refresh\RuleDataPuller;
use Mvx\ActiveCampaign\Rule\Validation\AcConditionUsageValidator;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataKind;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataRefresher;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataStore;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Tests\Fixtures\Webhook\WebhookFixtures;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\TestPayloadBuilder;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventHandler;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventMessage;
use Mvx\ActiveCampaign\Webhook\Security\WebhookTokenStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\CartException;
use Shopware\Core\Checkout\Cart\CartRuleLoader;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Checkout\Customer\SalesChannel\AccountService;
use Shopware\Core\Content\Product\Aggregate\ProductVisibility\ProductVisibilityDefinition;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteException;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rule Builder conditions on ActiveCampaign data against a fake ActiveCampaign: a promotion for
 * the tag "vip" (customer, guest by e-mail), no request to ActiveCampaign during login and
 * checkout, a tag webhook that changes the promotion on the next cart request, the data loaded
 * only when rules use ActiveCampaign conditions, the tag rule restriction, the scheduled pull, the
 * login refresh and the score metadata.
 */
#[CoversClass(ContactDataContextFactory::class)]
#[CoversClass(RuleUsageFlag::class)]
#[CoversClass(RuleDataPuller::class)]
#[CoversClass(ContactDataRefresher::class)]
#[CoversClass(AcConditionUsageValidator::class)]
final class RuleBuilderTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    /** @var array<string, int> handled envelopes per transport */
    private array $handled = [];

    private string $productId;

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        TestPayloadBuilder::reset(false);
        $this->handled = [];
        $config = $this->service(SystemConfigService::class);
        $config->set(Module::RuleBuilder->configKey(), true);
        $config->set(Module::Webhooks->configKey(), true);
        $config->set(ConfigKey::WEBHOOK_BASE_URL, 'https://shop.example');
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'webhooks' => true, 'ruleBuilder' => true]);
        $this->service(RuleUsageFlag::class)->invalidate();
        $this->productId = $this->newProduct();
    }

    protected function tearDown(): void
    {
        $this->service(RuleUsageFlag::class)->invalidate();
        $this->tearDownIndexing();
    }

    public function testPromotionForTagVipAppliesToTaggedCustomersAndGuestsByEmailOnly(): void
    {
        $this->newPromotion($this->newRule('mvxAcCustomerTag', ['operator' => '=', 'tagNames' => ['vip']]));
        $tagged = $this->newCustomerId();
        $untagged = $this->newCustomerId();
        $guest = $this->newGuest('guest-vip@example.com');
        $this->insertRemoteContact('9001', $this->customerEmail($tagged), $tagged, ['VIP', 'gold']);
        $this->insertRemoteContact('9002', $this->customerEmail($untagged), $untagged, ['gold']);
        // not linked to the guest (webhooks link the first customer only): matched by e-mail
        $this->insertRemoteContact('9003', 'Guest-VIP@example.com', null, ['vip']);

        static::assertTrue($this->hasPromotion($tagged), 'tag names are case-insensitive');
        static::assertFalse($this->hasPromotion($untagged));
        static::assertTrue($this->hasPromotion($guest), 'guest matched by e-mail');
        static::assertFalse($this->hasPromotion(null), 'anonymous visitors never match');
    }

    public function testEachConditionMatchesForCustomersAndGuests(): void
    {
        $scoreRule = fn (string $operator, float $score, ?string $connectionId = null): array => ['operator' => $operator, 'connectionId' => $connectionId ?? $this->connectionId, 'scoreId' => '3', 'score' => $score];
        $matrix = [
            'tag isOneOf' => ['mvxAcCustomerTag', ['operator' => '=', 'tagNames' => ['VIP']], true, false],
            'tag isNoneOf' => ['mvxAcCustomerTag', ['operator' => '!=', 'tagNames' => ['vip']], false, true],
            'tag empty' => ['mvxAcCustomerTag', ['operator' => 'empty'], false, true],
            'list active' => ['mvxAcCustomerList', ['operator' => '=', 'connectionId' => $this->connectionId, 'listIds' => ['7', '8'], 'status' => 'active'], true, false],
            'list unsubscribed' => ['mvxAcCustomerList', ['operator' => '=', 'connectionId' => $this->connectionId, 'listIds' => ['9'], 'status' => 'unsubscribed'], true, false],
            'list not active' => ['mvxAcCustomerList', ['operator' => '!=', 'connectionId' => $this->connectionId, 'listIds' => ['7'], 'status' => 'active'], false, true],
            'list other connection' => ['mvxAcCustomerList', ['operator' => '=', 'connectionId' => Uuid::randomHex(), 'listIds' => ['7'], 'status' => 'active'], false, false],
            'bounced hard' => ['mvxAcCustomerBounced', ['isBounced' => true, 'bounceType' => 'hard'], true, false],
            'bounced soft' => ['mvxAcCustomerBounced', ['isBounced' => true, 'bounceType' => 'soft'], false, false],
            'not bounced' => ['mvxAcCustomerBounced', ['isBounced' => false, 'bounceType' => 'any'], false, true],
            'score >= 40' => ['mvxAcCustomerLeadScore', $scoreRule('>=', 40), true, false],
            'score < 40' => ['mvxAcCustomerLeadScore', $scoreRule('<', 40), false, false],
            'score != 40' => ['mvxAcCustomerLeadScore', $scoreRule('!=', 40), true, true],
            'score other connection' => ['mvxAcCustomerLeadScore', $scoreRule('>=', 0, Uuid::randomHex()), false, false],
        ];
        /** @var array<string, string> $ruleIds */
        $ruleIds = [];
        foreach ($matrix as $name => [$type, $value]) {
            $ruleIds[$name] = $this->newRule($type, $value);
        }

        $customer = $this->newCustomerId();
        $guest = $this->newGuest('anna-guest@example.com');
        $other = $this->newCustomerId();
        $other2 = $this->newGuest('nobody-guest@example.com');
        foreach ([[$customer, $this->customerEmail($customer), '9101'], [null, 'anna-guest@example.com', '9102']] as [$customerId, $email, $remoteId]) {
            $this->insertRemoteContact($remoteId, $email, $customerId, ['vip'], [
                '7' => ['status' => 'active', 'at' => null, 'source' => 'public'],
                '9' => ['status' => 'unsubscribed', 'at' => null, 'source' => 'admin'],
            ], 'hard', ['3' => 50]);
        }

        foreach ([$customer, $guest] as $id) {
            $matched = $this->context($id)->getRuleIds();
            foreach ($matrix as $name => [, , $expected]) {
                static::assertSame($expected, \in_array($ruleIds[$name], $matched, true), $name . ' (with data, ' . ($id === $guest ? 'guest' : 'customer') . ')');
            }
        }
        foreach ([$other, $other2] as $id) {
            $matched = $this->context($id)->getRuleIds();
            foreach ($matrix as $name => [, , , $expected]) {
                static::assertSame($expected, \in_array($ruleIds[$name], $matched, true), $name . ' (without data)');
            }
        }
    }

    public function testLoginAndCheckoutNeverCallActiveCampaign(): void
    {
        $this->newPromotion($this->newRule('mvxAcCustomerTag', ['operator' => '=', 'tagNames' => ['vip']]));
        $this->newRule('mvxAcCustomerLeadScore', ['operator' => '>=', 'connectionId' => $this->connectionId, 'scoreId' => '3', 'score' => 10]);
        $customerId = $this->newCustomerId();
        $this->insertRemoteContact('9201', $this->customerEmail($customerId), $customerId, ['vip']);
        $this->resetIndexing();
        $this->activeCampaign->requests = [];

        $anonymous = $this->factory()->create(Uuid::randomHex(), TestDefaults::SALES_CHANNEL);
        $token = $this->service(AccountService::class)->loginById($customerId, $anonymous);
        $context = $this->factory()->create($token, TestDefaults::SALES_CHANNEL, [SalesChannelContextService::CUSTOMER_ID => $customerId]);
        $cart = $this->service(CartService::class)->getCart($token, $context);
        $cart = $this->service(CartService::class)->add($cart, $this->productLineItem(), $context);
        $this->service(CartService::class)->recalculate($cart, $context);

        static::assertCount(1, $cart->getLineItems()->filterType(LineItem::PROMOTION_LINE_ITEM_TYPE));
        static::assertSame([], $this->activeCampaign->requests, 'no HTTP request during login and rule evaluation');
        $refresh = array_values(array_filter(
            array_map(static fn ($envelope): object => $envelope->getMessage(), [...$this->memoryTransport(QueueName::BULK)->getSent()]),
            static fn (object $message): bool => $message instanceof RefreshContactDataMessage,
        ));
        static::assertCount(1, $refresh, 'the login refresh is queued (bulk lane), not run');
    }

    public function testTagWebhookChangesPromotionEligibilityWithoutNewLogin(): void
    {
        $this->newPromotion($this->newRule('mvxAcCustomerTag', ['operator' => '=', 'tagNames' => ['vip']]));
        $customerId = $this->newCustomerId();
        $this->runQueue();
        $remoteId = $this->store()->find(new SyncStateKey(SyncEntity::Customer, $customerId, $this->connectionId, RemoteType::Contact))?->remoteId;
        static::assertIsString($remoteId);
        $token = $this->service(WebhookTokenStore::class)->ensure($this->connectionId);
        $cartToken = Uuid::randomHex();
        static::assertFalse($this->hasPromotion($customerId, $cartToken));

        $start = microtime(true);
        $this->postWebhook($token, $this->tagWebhook('contact_tag_added', $remoteId, $customerId));
        $this->runQueue();
        static::assertTrue($this->hasPromotion($customerId, $cartToken), 'the next cart request applies the promotion');
        static::assertLessThan(60, microtime(true) - $start);

        $this->postWebhook($token, $this->tagWebhook('contact_tag_removed', $remoteId, $customerId));
        $this->runQueue();
        static::assertFalse($this->hasPromotion($customerId, $cartToken), 'removed with the tag');
    }

    public function testDataIsLoadedOnlyWhenRulesUseActiveCampaignConditions(): void
    {
        $customerId = $this->newCustomerId();
        $this->insertRemoteContact('9301', $this->customerEmail($customerId), $customerId, ['vip']);
        $this->newRule('customerLoggedIn', ['isLoggedIn' => true]);

        static::assertFalse($this->context($customerId)->getCustomer()?->hasExtension(ActiveCampaignContactData::EXTENSION));

        $this->newRule('mvxAcCustomerTag', ['operator' => '=', 'tagNames' => ['vip']]);
        $data = $this->context($customerId)->getCustomer()->getExtension(ActiveCampaignContactData::EXTENSION);
        static::assertInstanceOf(ActiveCampaignContactData::class, $data);
        static::assertTrue($data->hasTag('VIP'));

        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'ruleBuilder' => false]);
        static::assertFalse($this->context($customerId)->getCustomer()?->hasExtension(ActiveCampaignContactData::EXTENSION), 'module off: no data, no match');
    }

    public function testTagRulesCannotUseActiveCampaignConditions(): void
    {
        $acRule = $this->newRule('mvxAcCustomerTag', ['operator' => '=', 'tagNames' => ['vip']]);
        $plainRule = $this->newRule('customerLoggedIn', ['isLoggedIn' => true]);
        $customerId = $this->newCustomerId();

        $results = $this->service(CustomerRuleEvaluator::class)->evaluate([$customerId], [$acRule, $plainRule], Context::createDefaultContext());
        static::assertArrayHasKey($acRule, $results[$customerId] ?? []);
        static::assertNull($results[$customerId][$acRule], 'unusable: the tags are kept');
        static::assertTrue($results[$customerId][$plainRule] ?? null);

        try {
            $this->addTagRule($acRule);
            static::fail('a tag rule with an ActiveCampaign condition was saved');
        } catch (WriteException $e) {
            static::assertStringContainsString(AcConditionUsageValidator::MESSAGE_TAG_RULE, $e->getMessage());
        }

        $this->addTagRule($plainRule);
        try {
            $this->repo('rule_condition')->create([[
                'ruleId' => $plainRule,
                'type' => 'mvxAcCustomerBounced',
                'value' => ['isBounced' => true, 'bounceType' => 'any'],
            ]], Context::createDefaultContext());
            static::fail('an ActiveCampaign condition was added to a rule used by a tag rule');
        } catch (WriteException $e) {
            static::assertStringContainsString(AcConditionUsageValidator::MESSAGE_CONDITION, $e->getMessage());
        }
    }

    public function testPullAddsAndRemovesTagMembershipAndFillsListGaps(): void
    {
        $this->newRule('mvxAcCustomerTag', ['operator' => '=', 'tagNames' => ['vip']]);
        $this->newRule('mvxAcCustomerList', ['operator' => '=', 'connectionId' => $this->connectionId, 'listIds' => ['7'], 'status' => 'active']);
        $member = $this->newCustomerId();
        $former = $this->newCustomerId();
        $recent = $this->newCustomerId();
        $unsubscribed = $this->newCustomerId();
        $this->insertRemoteContact('9402', $this->customerEmail($former), $former, ['vip', 'gold'], lastEventAt: '2026-01-01 00:00:00.000');
        $this->insertRemoteContact('9403', $this->customerEmail($recent), $recent, ['vip'], lastEventAt: '2099-01-01 00:00:00.000');
        $this->insertRemoteContact('9404', $this->customerEmail($unsubscribed), $unsubscribed, null, ['7' => ['status' => 'unsubscribed', 'at' => '2026-12-01 00:00:00.000', 'source' => 'public']]);
        $vip = $this->activeCampaign->createTag('VIP');
        $this->activeCampaign->override('GET', 'contacts', FakeActiveCampaign::json(['contacts' => [
            ['id' => '9401', 'email' => strtoupper($this->customerEmail($member))],
            ['id' => '9404', 'email' => $this->customerEmail($unsubscribed)],
            ['id' => '9999', 'email' => 'not-a-customer@example.com'],
        ], 'meta' => ['total' => '3']]));

        $this->service(RuleDataPuller::class)->pull($this->service(ConnectionClientProvider::class)->forConnection($this->connectionId), $this->connectionId);

        static::assertSame(['vip'], $this->remoteTags('9401'), 'member: name as referenced by the condition');
        static::assertSame($member, $this->db()->fetchOne('SELECT LOWER(HEX(`customer_id`)) FROM `activecampaign_remote_contact` WHERE `remote_id` = ?', ['9401']));
        static::assertSame(['gold'], $this->remoteTags('9402'), 'no member any more');
        static::assertSame(['vip'], $this->remoteTags('9403'), 'a newer webhook wins');
        static::assertFalse($this->db()->fetchOne('SELECT 1 FROM `activecampaign_remote_contact` WHERE `remote_id` = ?', ['9999']), 'only local customers');
        $lists = json_decode(self::text($this->db()->fetchOne('SELECT `list_statuses` FROM `activecampaign_remote_contact` WHERE `remote_id` = ?', ['9401'])), true);
        static::assertSame('pull', \is_array($lists) && \is_array($lists['7'] ?? null) ? $lists['7']['source'] : null, 'gap filled');
        $lists = json_decode(self::text($this->db()->fetchOne('SELECT `list_statuses` FROM `activecampaign_remote_contact` WHERE `remote_id` = ?', ['9404'])), true);
        static::assertSame('unsubscribed', \is_array($lists) && \is_array($lists['7'] ?? null) ? $lists['7']['status'] : null, 'webhook statuses are never overwritten');
        $paths = array_map(static fn (array $request): string => $request['method'] . ' ' . $request['path'], $this->activeCampaign->requests);
        static::assertContains('GET contacts', $paths);
        static::assertGreaterThan(0, $vip);
    }

    public function testLoginRefreshFillsScoresTagsAndListGaps(): void
    {
        $customerId = $this->newCustomerId();
        $contactId = 9501;
        $this->activeCampaign->contacts[$contactId] = $this->customerEmail($customerId);
        $this->insertRemoteContact((string) $contactId, $this->customerEmail($customerId), $customerId, ['old'], ['8' => ['status' => 'unsubscribed', 'at' => null, 'source' => 'public']]);
        $this->activeCampaign->tagContact($contactId, $this->activeCampaign->createTag('VIP'));
        $this->activeCampaign->override('GET', 'contacts/9501/contactLists', FakeActiveCampaign::json(['contactLists' => [
            ['list' => '7', 'status' => '1'],
            ['list' => '8', 'status' => '1'],
        ]]));
        $this->activeCampaign->override('GET', 'contacts/9501/scoreValues', FakeActiveCampaign::json(['scoreValues' => [
            ['score' => '3', 'scoreValue' => '42'],
        ]]));
        $refresher = $this->service(ContactDataRefresher::class);
        static::assertFalse($refresher->isFresh($this->connectionId, $customerId));

        $refresher->refresh($this->service(ConnectionClientProvider::class)->forConnection($this->connectionId), $this->connectionId, $customerId);

        $data = $this->service(RemoteContactDataLoader::class)->load($this->connectionId, $customerId, $this->customerEmail($customerId));
        static::assertSame(['VIP'], $data->getTags());
        static::assertSame(42.0, $data->score('3'));
        $lists = $data->getListStatuses();
        ksort($lists);
        static::assertSame(['7' => 'active', '8' => 'unsubscribed'], $lists, 'gap filled, the webhook status of list 8 is kept');
        static::assertTrue($refresher->isFresh($this->connectionId, $customerId), 'debounced');
    }

    public function testScoreMetadataIsCachedForConnectionsWithTheModule(): void
    {
        $this->activeCampaign->override('GET', 'scores', FakeActiveCampaign::json(['scores' => [
            ['id' => '3', 'name' => 'Engagement', 'reltype' => 'contact', 'status' => '1'],
            ['id' => '4', 'name' => 'Deal score', 'reltype' => 'deal', 'status' => '1'],
        ], 'meta' => ['total' => '2']]));

        $this->service(RemoteMetadataRefresher::class)->refreshConnection($this->connectionId, [RemoteMetadataKind::Score]);

        $scores = $this->service(RemoteMetadataStore::class)->all($this->connectionId, RemoteMetadataKind::Score);
        static::assertSame([['id' => '3', 'name' => 'Engagement', 'status' => '1', 'parentId' => null]], array_map(static fn ($item): array => $item->toArray(), $scores));
    }

    private function hasPromotion(?string $customerId, ?string $token = null): bool
    {
        $token ??= Uuid::randomHex();
        $context = $this->context($customerId, $token);
        $cartService = $this->service(CartService::class);
        $cart = $cartService->getCart($token, $context);
        if ($cart->getLineItems()->filterType(LineItem::PRODUCT_LINE_ITEM_TYPE)->count() === 0) {
            try {
                $cart = $cartService->add($cart, $this->productLineItem(), $context);
            } catch (CartException $e) {
                static::fail($e->getMessage());
            }
        } else {
            $cart = $cartService->recalculate($cart, $context);
        }

        return $cart->getLineItems()->filterType(LineItem::PROMOTION_LINE_ITEM_TYPE)->count() > 0;
    }

    private function context(?string $customerId, ?string $token = null): SalesChannelContext
    {
        $context = $this->factory()->create(
            $token ?? Uuid::randomHex(),
            TestDefaults::SALES_CHANNEL,
            $customerId === null ? [] : [SalesChannelContextService::CUSTOMER_ID => $customerId],
        );
        $this->service(CartRuleLoader::class)->loadByToken($context, $context->getToken());

        return $context;
    }

    private function productLineItem(): LineItem
    {
        return (new LineItem($this->productId, LineItem::PRODUCT_LINE_ITEM_TYPE, $this->productId, 1))->setStackable(true)->setRemovable(true);
    }

    private function newProduct(): string
    {
        $id = Uuid::randomHex();
        $this->repo('product')->create([[
            'id' => $id,
            'productNumber' => 'AC-RULE-' . substr($id, 0, 8),
            'stock' => 100,
            'name' => 'Rule product',
            'price' => [['currencyId' => Defaults::CURRENCY, 'gross' => 100, 'net' => 84.03, 'linked' => false]],
            'tax' => ['name' => 'rule tax', 'taxRate' => 19],
            'active' => true,
            'visibilities' => [['salesChannelId' => TestDefaults::SALES_CHANNEL, 'visibility' => ProductVisibilityDefinition::VISIBILITY_ALL]],
        ]], Context::createDefaultContext());

        return $id;
    }

    private function newPromotion(string $ruleId): void
    {
        $this->repo('promotion')->create([[
            'id' => Uuid::randomHex(),
            'name' => 'ActiveCampaign VIP',
            'active' => true,
            'useCodes' => false,
            'useIndividualCodes' => false,
            'useSetGroups' => false,
            'salesChannels' => [['salesChannelId' => TestDefaults::SALES_CHANNEL, 'priority' => 1]],
            'personaRules' => [['id' => $ruleId]],
            'discounts' => [['scope' => 'cart', 'type' => 'percentage', 'value' => 10, 'considerAdvancedRules' => false]],
        ]], Context::createDefaultContext());
    }

    /**
     * @param array<string, mixed> $value
     */
    private function newRule(string $type, array $value): string
    {
        $id = Uuid::randomHex();
        $this->repo('rule')->create([[
            'id' => $id,
            'name' => 'AC rule ' . $type,
            'priority' => 1,
            'conditions' => [['type' => $type, 'value' => $value]],
        ]], Context::createDefaultContext());

        return $id;
    }

    private function addTagRule(string $ruleId): void
    {
        $this->repo('activecampaign_tag_rule')->create([[
            'connectionId' => $this->connectionId,
            'ruleId' => $ruleId,
            'tagName' => 'tagged',
        ]], Context::createDefaultContext());
    }

    private function newGuest(string $email): string
    {
        $id = $this->newCustomerId();
        $this->db()->executeStatement('UPDATE `customer` SET `guest` = 1, `email` = ? WHERE `id` = ?', [$email, Uuid::fromHexToBytes($id)]);

        return $id;
    }

    /**
     * @param list<string>|null                                                       $tags
     * @param array<array-key, array{status: string, at: ?string, source: ?string}> $lists
     * @param array<array-key, int|float>                                            $scores
     */
    private function insertRemoteContact(string $remoteId, string $email, ?string $customerId, ?array $tags, array $lists = [], ?string $bounceType = null, array $scores = [], ?string $lastEventAt = null): void
    {
        $this->db()->insert('activecampaign_remote_contact', [
            'id' => Uuid::randomBytes(),
            'connection_id' => Uuid::fromHexToBytes($this->connectionId),
            'remote_id' => $remoteId,
            'email' => mb_strtolower($email),
            'customer_id' => $customerId === null ? null : Uuid::fromHexToBytes($customerId),
            'tags' => $tags === null ? null : json_encode($tags, \JSON_THROW_ON_ERROR),
            'list_statuses' => $lists === [] ? null : json_encode($lists, \JSON_THROW_ON_ERROR),
            'bounce_type' => $bounceType,
            'scores' => $scores === [] ? null : json_encode($scores, \JSON_THROW_ON_ERROR),
            'last_event_at' => $lastEventAt,
            'created_at' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);
    }

    /**
     * @return list<string>|null
     */
    private function remoteTags(string $remoteId): ?array
    {
        $json = $this->db()->fetchOne('SELECT `tags` FROM `activecampaign_remote_contact` WHERE `remote_id` = ?', [$remoteId]);
        $tags = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($tags) ? array_values(array_filter($tags, 'is_string')) : null;
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    private function customerEmail(string $customerId): string
    {
        return 'ac-' . $customerId . '@example.com';
    }

    /**
     * @return array<mixed>
     */
    private function tagWebhook(string $type, string $remoteId, string $customerId): array
    {
        $data = WebhookFixtures::data($type, $remoteId, $this->customerEmail($customerId));
        $data['tag'] = 'vip';
        if (\is_array($data['contact'] ?? null)) {
            unset($data['contact']['tags']);
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     */
    private function postWebhook(string $token, array $data): void
    {
        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $browser->setServerParameters([]);
        $browser->request('POST', '/api/mvx-active-campaign/webhook/' . $this->connectionId . '/' . $token, $data, [], [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            'REMOTE_ADDR' => '203.0.113.' . random_int(1, 250),
        ], http_build_query($data));
        static::assertSame(Response::HTTP_ACCEPTED, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
    }

    /**
     * Handles the plugin's queued record and webhook messages until the queues are empty (the
     * live lane worker).
     */
    private function runQueue(): void
    {
        $this->drainCoreQueue();
        for ($i = 0; $i < 200; ++$i) {
            $envelope = null;
            foreach ([QueueName::LIVE, QueueName::BULK] as $name) {
                $sent = array_values([...$this->memoryTransport($name)->getSent()]);
                $envelope = $sent[$this->handled[$name] ?? 0] ?? null;
                if ($envelope !== null) {
                    $this->handled[$name] = ($this->handled[$name] ?? 0) + 1;

                    break;
                }
            }
            if ($envelope === null) {
                return;
            }
            $message = $envelope->getMessage();
            match (true) {
                $message instanceof AbstractSyncRecordsMessage => $this->service(SyncRecordsHandler::class)($message),
                $message instanceof ProcessWebhookEventMessage => $this->service(ProcessWebhookEventHandler::class)($message),
                default => null,
            };
            $this->drainCoreQueue();
        }
        static::fail('The queue did not drain.');
    }

    private function factory(): AbstractSalesChannelContextFactory
    {
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);

        return $factory;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = static::getContainer()->get($class);
        static::assertInstanceOf($class, $service);

        return $service;
    }
}
