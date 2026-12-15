<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Flow;

use Mvx\ActiveCampaign\Flow\Config\FlowActionConfig;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowActionConfig::class)]
#[CoversClass(FlowActionType::class)]
final class FlowActionConfigTest extends TestCase
{
    private const CONNECTION = '0191a0b0c0d0e0f00112233445566778';

    public function testActionNamesAndKinds(): void
    {
        static::assertSame('action.mvx_active_campaign.add_tag', FlowActionType::AddTag->actionName());
        static::assertSame(FlowActionType::UpdateField, FlowActionType::fromActionName('action.mvx_active_campaign.update_field'));
        static::assertNull(FlowActionType::fromActionName('action.add.order.tag'));
        static::assertFalse(FlowActionType::TrackEvent->isConnectionBound());
        static::assertTrue(FlowActionType::AddAutomation->isConnectionBound());
        static::assertTrue(FlowActionType::SubscribeList->needsConsent());
        static::assertFalse(FlowActionType::UnsubscribeList->needsConsent());
    }

    public function testTagsAreDeduplicatedAndChecked(): void
    {
        $result = FlowActionConfig::normalize(FlowActionType::AddTag, ['tags' => ['VIP', 'vip', 'order']]);
        static::assertSame([], $result['errors']);
        static::assertSame(['vip', 'order'], $result['config']['tags']);

        static::assertNotSame([], FlowActionConfig::normalize(FlowActionType::AddTag, ['tags' => []])['errors']);
        static::assertNotSame([], FlowActionConfig::normalize(FlowActionType::RemoveTag, ['tags' => ['a,b']])['errors']);
        static::assertNotSame([], FlowActionConfig::normalize(FlowActionType::AddTag, ['tags' => array_map('strval', range(1, 21))])['errors']);
    }

    public function testConnectionBoundActionsNeedConnectionAndId(): void
    {
        $errors = FlowActionConfig::normalize(FlowActionType::SubscribeList, ['listId' => 'x'])['errors'];
        static::assertCount(2, $errors);

        $result = FlowActionConfig::normalize(FlowActionType::SubscribeList, ['connectionId' => strtoupper(self::CONNECTION), 'listId' => 3, 'listName' => ' News ']);
        static::assertSame([], $result['errors']);
        static::assertSame(['connectionId' => self::CONNECTION, 'listId' => '3', 'listName' => 'News', 'otherLegalBasis' => false], $result['config']);

        $result = FlowActionConfig::normalize(FlowActionType::AddAutomation, ['connectionId' => self::CONNECTION, 'automationId' => '8', 'otherLegalBasis' => true]);
        static::assertSame([], $result['errors']);
        static::assertArrayNotHasKey('otherLegalBasis', $result['config'], 'only consent actions carry the override');
    }

    public function testTrackEventNameAndOverride(): void
    {
        $result = FlowActionConfig::normalize(FlowActionType::TrackEvent, ['eventName' => ' Order_Flow ', 'eventData' => 'x', 'otherLegalBasis' => true]);
        static::assertSame([], $result['errors']);
        static::assertSame(['eventName' => 'order_flow', 'eventData' => 'x', 'otherLegalBasis' => true], $result['config']);

        static::assertNotSame([], FlowActionConfig::normalize(FlowActionType::TrackEvent, ['eventName' => 'bad name'])['errors']);
        static::assertNotSame([], FlowActionConfig::normalize(FlowActionType::TrackEvent, ['eventName' => 'order_placed'])['errors'], 'catalog names are reserved');
        static::assertFalse(FlowActionConfig::normalize(FlowActionType::TrackEvent, ['eventName' => 'a', 'otherLegalBasis' => 'yes'])['config']['otherLegalBasis']);
    }

    public function testUpdateFieldAcceptsStandardAndCustomFields(): void
    {
        foreach (['firstName', 'phone', 'field:12'] as $field) {
            static::assertSame([], FlowActionConfig::normalize(FlowActionType::UpdateField, ['connectionId' => self::CONNECTION, 'field' => $field, 'value' => ''])['errors'], $field);
        }
        static::assertNotSame([], FlowActionConfig::normalize(FlowActionType::UpdateField, ['connectionId' => self::CONNECTION, 'field' => 'email', 'value' => 'x'])['errors']);
        static::assertNotSame([], FlowActionConfig::normalize(FlowActionType::UpdateField, ['connectionId' => self::CONNECTION, 'field' => 'field:0', 'value' => 'x'])['errors']);
        static::assertNotSame([], FlowActionConfig::normalize(FlowActionType::UpdateField, ['connectionId' => self::CONNECTION, 'field' => 'firstName', 'value' => str_repeat('x', 1001)])['errors']);
    }

    public function testCrmActions(): void
    {
        $connectionId = '0190a1b2c3d4e5f60718293a4b5c6d7e';
        static::assertSame(
            ['config' => ['connectionId' => $connectionId, 'pipelineId' => '3', 'pipelineName' => 'Sales', 'stageId' => null, 'stageName' => null], 'errors' => []],
            FlowActionConfig::normalize(FlowActionType::CreateDeal, ['connectionId' => $connectionId, 'pipelineId' => 3, 'pipelineName' => 'Sales']),
        );
        static::assertSame(['config' => ['text' => 'Call back'], 'errors' => []], FlowActionConfig::normalize(FlowActionType::AddNote, ['text' => ' Call back ']));
        static::assertSame(['text: enter the note.'], FlowActionConfig::normalize(FlowActionType::AddNote, ['text' => ''])['errors']);
        $task = FlowActionConfig::normalize(FlowActionType::CreateTask, ['connectionId' => $connectionId, 'title' => 'Call', 'assigneeId' => '4']);
        static::assertSame([], $task['errors']);
        static::assertSame([2, '4', null], [$task['config']['dueDays'], $task['config']['assigneeId'], $task['config']['taskTypeId']]);
        static::assertSame(
            ['title: enter the task title.', 'dueDays: a number from 0 to 365.'],
            FlowActionConfig::normalize(FlowActionType::CreateTask, ['connectionId' => $connectionId, 'dueDays' => 400])['errors'],
        );
        static::assertTrue(FlowActionType::CreateTask->isCrm());
        static::assertFalse(FlowActionType::AddNote->isConnectionBound());

        $campaignId = str_repeat('c', 32);
        static::assertSame(
            ['config' => ['connectionId' => $connectionId, 'campaignId' => $campaignId, 'campaignName' => 'Welcome'], 'errors' => []],
            FlowActionConfig::normalize(FlowActionType::IssueCoupon, ['connectionId' => $connectionId, 'campaignId' => strtoupper($campaignId), 'campaignName' => 'Welcome']),
        );
        static::assertSame(['campaignId: choose a coupon campaign.'], FlowActionConfig::normalize(FlowActionType::IssueCoupon, ['connectionId' => $connectionId])['errors']);
        static::assertTrue(FlowActionType::IssueCoupon->isConnectionBound());
        static::assertFalse(FlowActionType::IssueCoupon->needsConsent());
    }
}
