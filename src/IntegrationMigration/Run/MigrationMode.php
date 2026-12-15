<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Run;

/**
 * How the data of the previous integration is taken over.
 */
enum MigrationMode: string
{
    /** The plugin writes into the DeepData connection of the previous integration (history kept). */
    case Adopt = 'adopt';
    /** The plugin keeps its own DeepData connection; orders already in the old one are not sent again. */
    case Parallel = 'parallel';
    /** No DeepData changes: contacts and fields only. */
    case ContactsOnly = 'contacts_only';

    public function needsLegacyConnection(): bool
    {
        return $this !== self::ContactsOnly;
    }
}
