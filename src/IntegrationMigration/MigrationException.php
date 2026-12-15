<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration;

/**
 * A migration request that cannot be carried out; the code is returned to the administration and
 * the CLI.
 */
final class MigrationException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function connectionNotFound(): self
    {
        return new self('connection_not_found', 'The connection was not found or cannot be used.');
    }

    public static function runNotFound(): self
    {
        return new self('run_not_found', 'The migration run was not found.');
    }

    public static function alreadyRunning(): self
    {
        return new self('run_active', 'A migration run of this connection is still in progress.');
    }

    public static function resyncActive(): self
    {
        return new self('resync_active', 'A full synchronisation of this connection is running; apply the migration when it is done.');
    }

    public static function legacyConnectionRequired(): self
    {
        return new self('legacy_connection_required', 'Choose the DeepData connection of the previous integration (it must not be the plugin\'s own).');
    }

    public static function notReviewed(): self
    {
        return new self('dry_run_required', 'Only a finished dry run younger than 24 hours can be applied; start a new dry run.');
    }

    public static function notResumable(): self
    {
        return new self('not_resumable', 'Only a dry run or an apply in progress can be resumed.');
    }
}
