<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Metadata\Remote;

/**
 * Kinds of named ActiveCampaign objects in the metadata cache. A new kind needs a case here and its
 * fetch in RemoteMetadataRefresher (CRM kinds: in CrmMetadataRefresher).
 */
enum RemoteMetadataKind: string
{
    case List = 'list';
    case Automation = 'automation';
    case Score = 'score';
    // CRM module (Crm\Metadata\CrmMetadataRefresher)
    case Pipeline = 'pipeline';
    case Stage = 'stage';
    case User = 'user';
    case TaskType = 'task_type';
    case DealField = 'deal_field';
    case AccountField = 'account_field';

    public function isCrm(): bool
    {
        return !\in_array($this, [self::List, self::Automation, self::Score], true);
    }
}
