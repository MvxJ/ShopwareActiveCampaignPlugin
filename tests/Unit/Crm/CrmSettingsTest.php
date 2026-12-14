<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Crm;

use Mvx\ActiveCampaign\Crm\Account\AccountKey;
use Mvx\ActiveCampaign\Crm\Deal\StageMapper;
use Mvx\ActiveCampaign\Crm\Settings\CrmSettings;
use Mvx\ActiveCampaign\Crm\Settings\DealScope;
use Mvx\ActiveCampaign\Crm\Settings\DealStatus;
use Mvx\ActiveCampaign\Crm\Settings\StageRule;
use Mvx\ActiveCampaign\Crm\Settings\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CrmSettings::class)]
#[CoversClass(StageRule::class)]
#[CoversClass(StageMapper::class)]
#[CoversClass(AccountKey::class)]
final class CrmSettingsTest extends TestCase
{
    public function testDefaultsAreB2bWithAccountsAndTwoDueDays(): void
    {
        ['settings' => $settings, 'errors' => $errors] = CrmSettings::fromArray([]);

        static::assertSame([], $errors);
        static::assertSame(DealScope::B2b, $settings->dealScope);
        static::assertTrue($settings->accountsEnabled);
        static::assertSame(2, $settings->taskDueDays);
        static::assertNull($settings->pipelineId);
    }

    public function testValidSettingsRoundTrip(): void
    {
        $data = [
            'pipelineId' => '3', 'defaultStageId' => '10',
            'stageRules' => [['machine' => 'order', 'state' => 'completed', 'stageId' => '13', 'status' => 'won'], ['machine' => 'delivery', 'state' => 'shipped', 'stageId' => '12', 'status' => null]],
            'dealScope' => 'all', 'minAmount' => 100.5, 'dealOwnerId' => '2', 'taskThreshold' => 1000, 'taskDueDays' => 5,
            'taskAssigneeId' => '4', 'taskTypeId' => '1', 'accountsEnabled' => false,
        ];
        ['settings' => $settings, 'errors' => $errors] = CrmSettings::fromArray($data);

        static::assertSame([], $errors);
        static::assertEquals(array_replace($data, ['taskThreshold' => 1000.0]), $settings->toArray());
        static::assertEquals($settings, CrmSettings::fromArray($settings->toArray())['settings']);
    }

    public function testInvalidValuesAreReported(): void
    {
        ['errors' => $errors] = CrmSettings::fromArray([
            'pipelineId' => 'abc', 'dealScope' => 'some', 'minAmount' => -1, 'taskDueDays' => 400,
            'stageRules' => [['machine' => 'invoice', 'state' => 'paid', 'stageId' => '1'], ['machine' => 'order', 'state' => 'open']],
        ]);

        static::assertCount(6, $errors, implode("\n", $errors));
    }

    public function testFirstMatchingRuleWinsAndNoMatchKeepsTheStage(): void
    {
        $rules = StageMapper::defaultRules(['new' => '10', 'paid' => '11', 'shipped' => '12', 'completed' => '13']);

        static::assertSame('10', StageMapper::map($rules, ['order' => 'open', 'payment' => 'open'])?->stageId);
        static::assertSame('11', StageMapper::map($rules, ['order' => 'in_progress', 'payment' => 'paid'])?->stageId);
        static::assertSame('12', StageMapper::map($rules, ['order' => 'in_progress', 'payment' => 'paid', 'delivery' => 'shipped'])?->stageId, 'shipped before paid');
        $won = StageMapper::map($rules, ['order' => 'completed', 'payment' => 'paid', 'delivery' => 'shipped']);
        static::assertSame(['13', DealStatus::Won], [$won?->stageId, $won?->status]);
        $lost = StageMapper::map($rules, ['order' => 'cancelled', 'payment' => 'paid']);
        static::assertSame([null, DealStatus::Lost], [$lost?->stageId, $lost?->status], 'lost keeps the stage');
        static::assertNull(StageMapper::map($rules, ['order' => 'in_progress', 'payment' => 'authorized']));
        static::assertNull(StageMapper::map([new StageRule(StateMachine::Payment, 'paid', '1')], []));
    }

    public function testAccountKeyPrefersTheVatIdAndNormalizesNames(): void
    {
        static::assertSame('vat:DE123456789', AccountKey::of('Acme GmbH', 'de 123.456-789'));
        static::assertSame('name:acme gmbh', AccountKey::of("  ACME \t GmbH ", null));
        static::assertSame(AccountKey::of('Acme  GmbH', ''), AccountKey::of('acme gmbh', null));
    }
}
