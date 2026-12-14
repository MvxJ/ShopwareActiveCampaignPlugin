<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Crud;

/**
 * Resources that are accessed through the generic CrudResource (arrays, no DTOs yet). The task that
 * first uses a resource adds typed DTOs. Not every resource supports every operation (e.g.
 * automations, campaigns and segments are read-only through API v3).
 *
 * Paths of Goals and Conversions are not confirmed on a sandbox account yet (@todo sandbox).
 */
enum CrudResourceType: string
{
    case Deals = 'deals';
    case Pipelines = 'dealGroups';
    case Stages = 'dealStages';
    case Accounts = 'accounts';
    case Notes = 'notes';
    case Tasks = 'dealTasks';
    case AccountContacts = 'accountContacts';
    case TaskTypes = 'dealTasktypes';
    case DealFields = 'dealCustomFieldMeta';
    case AccountFields = 'accountCustomFieldMeta';
    case Automations = 'automations';
    case Forms = 'forms';
    case Campaigns = 'campaigns';
    case Segments = 'segments';
    case Scores = 'scores';
    case Goals = 'goals';
    case Conversions = 'conversions';

    public function path(): string
    {
        return $this->value;
    }

    /**
     * Key of the list in collection responses.
     */
    public function collectionKey(): string
    {
        return $this->value;
    }

    /**
     * Key of the object in request and single-object response bodies.
     */
    public function singularKey(): string
    {
        return match ($this) {
            self::Deals => 'deal',
            self::Pipelines => 'dealGroup',
            self::Stages => 'dealStage',
            self::Accounts => 'account',
            self::Notes => 'note',
            self::Tasks => 'dealTask',
            self::AccountContacts => 'accountContact',
            self::TaskTypes => 'dealTasktype',
            // @todo sandbox the singular keys of the custom field meta resources
            self::DealFields => 'dealCustomFieldMetum',
            self::AccountFields => 'accountCustomFieldMetum',
            self::Automations => 'automation',
            self::Forms => 'form',
            self::Campaigns => 'campaign',
            self::Segments => 'segment',
            self::Scores => 'score',
            self::Goals => 'goal',
            self::Conversions => 'conversion',
        };
    }
}
