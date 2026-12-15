<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Run;

enum MigrationStatus: string
{
    /** The dry run reads ActiveCampaign and writes the report. */
    case DryRun = 'dry_run';
    /** The dry run is done; the report can be reviewed and applied. */
    case Reviewed = 'reviewed';
    case Applying = 'applying';
    case Done = 'done';
    case Failed = 'failed';

    public function isActive(): bool
    {
        return $this === self::DryRun || $this === self::Applying;
    }
}
