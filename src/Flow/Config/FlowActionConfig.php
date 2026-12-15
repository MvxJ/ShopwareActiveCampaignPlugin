<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Config;

use Mvx\ActiveCampaign\Config\TagName;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Tracking\Event\CustomEventName;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Config of a flow action (flow_sequence.config), checked on write (Validation\FlowSequenceConfigValidator)
 * and again when the flow runs. Keys:
 *
 *  - add_tag, remove_tag: tags (1-20 names)
 *  - subscribe_list, unsubscribe_list: connectionId, listId, listName; subscribe also otherLegalBasis
 *  - add_automation, remove_automation: connectionId, automationId, automationName
 *  - track_event: eventName, eventData (optional, static text), otherLegalBasis
 *  - update_field: connectionId, field (firstName, lastName, phone or field:<id>), fieldLabel, value
 *  - create_deal: connectionId, pipelineId, pipelineName, stageId, stageName (all optional but the connection)
 *  - add_note: text (static text, no Twig)
 *  - create_task: connectionId, title, dueDays (0-365, default 2), assigneeId, assigneeName, taskTypeId, taskTypeName
 *  - issue_coupon: connectionId, campaignId (coupon campaign of the connection), campaignName
 *
 * Names (listName, automationName, fieldLabel, pipelineName, campaignName, ...) are only shown in the administration.
 */
final class FlowActionConfig
{
    public const MAX_TAGS = 20;
    public const MAX_VALUE_LENGTH = 1000;
    public const MAX_NOTE_LENGTH = 5000;
    public const STANDARD_FIELDS = ['firstName', 'lastName', 'phone'];

    private function __construct()
    {
    }

    /**
     * @param array<mixed> $config
     *
     * @return array{config: array<string, mixed>, errors: list<string>} the normalized config and the problems
     */
    public static function normalize(FlowActionType $type, array $config): array
    {
        $errors = [];
        $result = [];

        if ($type->isConnectionBound()) {
            $connectionId = \is_string($config['connectionId'] ?? null) ? strtolower($config['connectionId']) : '';
            if (!Uuid::isValid($connectionId)) {
                $errors[] = 'connectionId: choose an ActiveCampaign connection.';
            }
            $result['connectionId'] = $connectionId;
        }

        switch ($type) {
            case FlowActionType::AddTag:
            case FlowActionType::RemoveTag:
                $tags = \is_array($config['tags'] ?? null) ? array_values($config['tags']) : [];
                $names = [];
                foreach ($tags as $tag) {
                    $error = TagName::error($tag);
                    if ($error !== null || !\is_string($tag)) {
                        $errors[] = 'tags: ' . ($error ?? 'must be text.');

                        continue;
                    }
                    $names[mb_strtolower($tag)] = $tag;
                }
                if ($names === [] && $errors === []) {
                    $errors[] = 'tags: add at least one tag.';
                }
                if (\count($names) > self::MAX_TAGS) {
                    $errors[] = 'tags: at most ' . self::MAX_TAGS . ' tags.';
                }
                $result['tags'] = array_values($names);
                break;
            case FlowActionType::SubscribeList:
            case FlowActionType::UnsubscribeList:
                $result['listId'] = self::id($config['listId'] ?? null);
                if ($result['listId'] === null) {
                    $errors[] = 'listId: choose a list.';
                }
                $result['listName'] = self::text($config['listName'] ?? null);
                break;
            case FlowActionType::AddAutomation:
            case FlowActionType::RemoveAutomation:
                $result['automationId'] = self::id($config['automationId'] ?? null);
                if ($result['automationId'] === null) {
                    $errors[] = 'automationId: choose an automation.';
                }
                $result['automationName'] = self::text($config['automationName'] ?? null);
                break;
            case FlowActionType::TrackEvent:
                $name = \is_string($config['eventName'] ?? null) ? CustomEventName::normalize($config['eventName']) : null;
                if ($name === null) {
                    $errors[] = 'eventName: 1-32 characters a-z, 0-9 and _, not a name of the tracked event catalog.';
                }
                $result['eventName'] = $name ?? '';
                $data = $config['eventData'] ?? null;
                if ($data !== null && !\is_string($data)) {
                    $errors[] = 'eventData: must be text.';
                }
                $result['eventData'] = \is_string($data) && trim($data) !== '' ? mb_substr(trim($data), 0, self::MAX_VALUE_LENGTH) : null;
                break;
            case FlowActionType::UpdateField:
                $field = \is_string($config['field'] ?? null) ? $config['field'] : '';
                if (!\in_array($field, self::STANDARD_FIELDS, true) && preg_match('/^field:[1-9]\d*$/', $field) !== 1) {
                    $errors[] = 'field: choose a contact field.';
                }
                $result['field'] = $field;
                $result['fieldLabel'] = self::text($config['fieldLabel'] ?? null);
                $value = $config['value'] ?? '';
                if (!\is_scalar($value)) {
                    $errors[] = 'value: must be text.';
                    $value = '';
                }
                $value = (string) $value;
                if (mb_strlen($value) > self::MAX_VALUE_LENGTH) {
                    $errors[] = 'value: at most ' . self::MAX_VALUE_LENGTH . ' characters.';
                }
                $result['value'] = $value;
                break;
            case FlowActionType::CreateDeal:
                $result['pipelineId'] = self::id($config['pipelineId'] ?? null);
                $result['pipelineName'] = self::text($config['pipelineName'] ?? null);
                $result['stageId'] = self::id($config['stageId'] ?? null);
                $result['stageName'] = self::text($config['stageName'] ?? null);
                break;
            case FlowActionType::AddNote:
                $text = \is_string($config['text'] ?? null) ? trim($config['text']) : '';
                if ($text === '') {
                    $errors[] = 'text: enter the note.';
                }
                if (mb_strlen($text) > self::MAX_NOTE_LENGTH) {
                    $errors[] = 'text: at most ' . self::MAX_NOTE_LENGTH . ' characters.';
                }
                $result['text'] = $text;
                break;
            case FlowActionType::CreateTask:
                $title = self::text($config['title'] ?? null);
                if ($title === null) {
                    $errors[] = 'title: enter the task title.';
                }
                $result['title'] = $title ?? '';
                $dueDays = filter_var($config['dueDays'] ?? 2, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 365]]);
                if ($dueDays === false) {
                    $errors[] = 'dueDays: a number from 0 to 365.';
                    $dueDays = 2;
                }
                $result['dueDays'] = $dueDays;
                $result['assigneeId'] = self::id($config['assigneeId'] ?? null);
                $result['assigneeName'] = self::text($config['assigneeName'] ?? null);
                $result['taskTypeId'] = self::id($config['taskTypeId'] ?? null);
                $result['taskTypeName'] = self::text($config['taskTypeName'] ?? null);
                break;
            case FlowActionType::IssueCoupon:
                $campaignId = \is_string($config['campaignId'] ?? null) ? strtolower($config['campaignId']) : '';
                if (!Uuid::isValid($campaignId)) {
                    $errors[] = 'campaignId: choose a coupon campaign.';
                }
                $result['campaignId'] = $campaignId;
                $result['campaignName'] = self::text($config['campaignName'] ?? null);
                break;
        }

        if ($type->needsConsent()) {
            $result['otherLegalBasis'] = ($config['otherLegalBasis'] ?? false) === true;
        }

        return ['config' => $result, 'errors' => $errors];
    }

    private static function id(mixed $value): ?string
    {
        if (\is_int($value) && $value > 0) {
            return (string) $value;
        }

        return \is_string($value) && preg_match('/^[1-9]\d{0,18}$/', $value) === 1 ? $value : null;
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 255) : null;
    }
}
