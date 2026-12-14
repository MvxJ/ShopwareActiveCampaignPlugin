<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Metadata\Remote;

/**
 * Kinds of named ActiveCampaign objects in the metadata cache. A new kind needs a case here and its
 * fetch in RemoteMetadataRefresher.
 */
enum RemoteMetadataKind: string
{
    case List = 'list';
    case Automation = 'automation';
    case Score = 'score';
}
