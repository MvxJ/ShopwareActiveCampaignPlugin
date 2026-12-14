<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Sync\State;

use Mvx\ActiveCampaign\Sync\State\PayloadHasher;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PayloadHasher::class)]
final class PayloadHasherTest extends TestCase
{
    public function testHashIsSha256HexOfCanonicalJson(): void
    {
        $hash = (new PayloadHasher())->hash(['b' => 1, 'a' => 'x']);

        static::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash);
        static::assertSame(hash('sha256', '{"a":"x","b":1}'), $hash);
    }

    public function testKeyOrderDoesNotMatterAtAnyDepth(): void
    {
        $hasher = new PayloadHasher();

        static::assertSame(
            $hasher->hash(['contact' => ['email' => 'a@example.com', 'fieldValues' => ['z' => 1, 'y' => 2]], 'id' => 5]),
            $hasher->hash(['id' => 5, 'contact' => ['fieldValues' => ['y' => 2, 'z' => 1], 'email' => 'a@example.com']]),
        );
    }

    public function testListOrderMatters(): void
    {
        $hasher = new PayloadHasher();

        static::assertNotSame($hasher->hash(['tags' => ['a', 'b']]), $hasher->hash(['tags' => ['b', 'a']]));
    }

    public function testTypesAreSignificant(): void
    {
        $hasher = new PayloadHasher();

        static::assertNotSame($hasher->hash(['price' => 1.0]), $hasher->hash(['price' => 1]));
        static::assertNotSame($hasher->hash(['id' => '1']), $hasher->hash(['id' => 1]));
        static::assertNotSame($hasher->hash(['a' => null]), $hasher->hash([]));
        static::assertNotSame($hasher->hash(['list' => []]), $hasher->hash(['list' => ['x' => 1]]));
    }

    public function testUnicodeSlashesDatesAndEnumsAreNormalised(): void
    {
        static::assertSame(
            '{"date":"2026-12-01T10:00:00+00:00","name":"Zażółć/ß","status":"synced"}',
            PayloadHasher::canonicalJson([
                'status' => SyncStatus::Synced,
                'name' => 'Zażółć/ß',
                'date' => new \DateTimeImmutable('2026-12-01 10:00:00', new \DateTimeZone('UTC')),
            ]),
        );
    }

    public function testNumericKeysStayAnObject(): void
    {
        static::assertSame('{"lists":{"3":1,"7":2}}', PayloadHasher::canonicalJson(['lists' => [7 => 2, 3 => 1]]));
    }
}
