<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow;

/**
 * The plugin's Flow Builder actions. The action name is action.mvx_active_campaign.<value>. Ids of
 * lists, automations and custom fields belong to one ActiveCampaign account, so their configs carry
 * the connection id (connection bound); tag and event names work on every connection. Deal, note
 * and task actions are reserved for the CRM module.
 */
enum FlowActionType: string
{
    public const NAME_PREFIX = 'action.mvx_active_campaign.';

    case AddTag = 'add_tag';
    case RemoveTag = 'remove_tag';
    case SubscribeList = 'subscribe_list';
    case UnsubscribeList = 'unsubscribe_list';
    case AddAutomation = 'add_automation';
    case RemoveAutomation = 'remove_automation';
    case TrackEvent = 'track_event';
    case UpdateField = 'update_field';

    public function actionName(): string
    {
        return self::NAME_PREFIX . $this->value;
    }

    public static function fromActionName(string $actionName): ?self
    {
        return str_starts_with($actionName, self::NAME_PREFIX) ? self::tryFrom(substr($actionName, \strlen(self::NAME_PREFIX))) : null;
    }

    public function isConnectionBound(): bool
    {
        return match ($this) {
            self::AddTag, self::RemoveTag, self::TrackEvent => false,
            default => true,
        };
    }

    /**
     * Actions that need the contact's marketing consent unless the merchant declares another legal basis.
     */
    public function needsConsent(): bool
    {
        return $this === self::SubscribeList || $this === self::TrackEvent;
    }
}
