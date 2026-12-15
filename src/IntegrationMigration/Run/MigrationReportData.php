<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Run;

use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;
use Mvx\ActiveCampaign\Privacy\Retention\RetentionPrunerInterface;

/**
 * Personal data of the migration report (e-mail addresses of its lines): erased and exported by
 * address, and removed with the run 30 days after it ended (activecampaign_migration_run holds no
 * personal data).
 */
final readonly class MigrationReportData implements LocalDataEraserInterface, SubjectDataProviderInterface, RetentionPrunerInterface
{
    public function __construct(
        private MigrationItemStore $items,
        private MigrationRunStore $runs,
    ) {
    }

    public static function tables(): array
    {
        return [MigrationItemStore::TABLE];
    }

    public function key(): string
    {
        return 'migrationReport';
    }

    public function name(): string
    {
        return 'migration_runs';
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        return $this->items->deleteByEmails($subject->emails);
    }

    public function export(ErasureSubject $subject): array
    {
        return array_map(static fn (array $item): array => array_diff_key($item, ['id' => true]), $this->items->findByEmails($subject->emails));
    }

    public function prune(\DateTimeImmutable $now): int
    {
        return $this->runs->prune($now);
    }
}
