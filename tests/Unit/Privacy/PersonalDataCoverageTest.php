<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Privacy;

use Mvx\ActiveCampaign\Lifecycle\Uninstall\PluginTables;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\NoPersonalData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every plugin table is either cleaned on erasure or explicitly marked as holding no personal data.
 */
#[CoversClass(NoPersonalData::class)]
final class PersonalDataCoverageTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src';

    public function testEveryPluginTableHasAnEraserOrIsMarked(): void
    {
        $erased = $this->erasedTables();
        $marked = [...NoPersonalData::TABLES, ...NoPersonalData::KEPT_FOR_ERASURE];

        $missing = array_values(array_diff(PluginTables::ALL, $erased, $marked));
        static::assertSame([], $missing, 'Add a LocalDataEraserInterface for these tables or list them in NoPersonalData.');

        static::assertSame([], array_values(array_intersect($erased, $marked)), 'A table is erased and marked as without personal data.');
        static::assertSame([], array_values(array_diff($marked, PluginTables::ALL)), 'NoPersonalData lists unknown tables.');
        static::assertSame([], array_values(array_diff($erased, PluginTables::ALL)), 'An eraser cleans an unknown table.');
    }

    /**
     * @return list<string>
     */
    private function erasedTables(): array
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC . '/', \FilesystemIterator::SKIP_DOTS));
        $tables = [];
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php' || str_contains($file->getPathname(), '/Resources/')) {
                continue;
            }
            $relative = substr($file->getPathname(), \strlen(self::SRC . '/'), -4);
            $class = 'Mvx\\ActiveCampaign\\' . str_replace('/', '\\', $relative);
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new \ReflectionClass($class);
            if ($reflection->isInstantiable() && $reflection->implementsInterface(LocalDataEraserInterface::class)) {
                /** @var class-string<LocalDataEraserInterface> $class */
                array_push($tables, ...$class::tables());
            }
        }

        return array_values(array_unique($tables));
    }
}
