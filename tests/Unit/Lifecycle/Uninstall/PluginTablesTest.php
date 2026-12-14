<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Lifecycle\Uninstall;

use Mvx\ActiveCampaign\Lifecycle\Uninstall\PluginTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PluginTables::class)]
final class PluginTablesTest extends TestCase
{
    private const MIGRATION_DIR = __DIR__ . '/../../../../src/Migration';

    public function testEveryTableCreatedByAMigrationIsDroppedOnUninstall(): void
    {
        $missing = array_values(array_diff($this->tablesCreatedByMigrations(), $this->pluginTables()));

        static::assertSame([], $missing, 'Add these tables to PluginTables::ALL so a full uninstall drops them.');
    }

    public function testTableNamesAreUniqueAndPrefixed(): void
    {
        $tables = $this->pluginTables();
        static::assertSame(array_values(array_unique($tables)), $tables);

        foreach ($tables as $table) {
            static::assertMatchesRegularExpression('/^activecampaign_[a-z0-9_]+$/', $table);
        }
    }

    /**
     * @return list<string>
     */
    private function pluginTables(): array
    {
        return PluginTables::ALL;
    }

    /**
     * @return list<string>
     */
    private function tablesCreatedByMigrations(): array
    {
        $files = glob(self::MIGRATION_DIR . '/*.php') ?: [];

        $tables = [];
        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $source, $matches);
            foreach ($matches[1] as $table) {
                $tables[] = $table;
            }
        }

        return array_values(array_unique($tables));
    }
}
