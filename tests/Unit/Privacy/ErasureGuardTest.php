<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Privacy;

use Mvx\ActiveCampaign\Privacy\Erasure\ErasureGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ErasureGuard::class)]
final class ErasureGuardTest extends TestCase
{
    public function testOldRecordsStayErasedUntilANewRelationship(): void
    {
        $erasedAt = new \DateTimeImmutable('2026-05-10 12:00:00');
        $before = new \DateTimeImmutable('2026-01-01');
        $after = new \DateTimeImmutable('2026-05-11');

        static::assertTrue(ErasureGuard::isErased($erasedAt, $before, null), 'old record, no consent');
        static::assertTrue(ErasureGuard::isErased($erasedAt, null, null), 'unknown creation time');
        static::assertTrue(ErasureGuard::isErased($erasedAt, $before, $before), 'consent older than the erasure');
        static::assertTrue(ErasureGuard::isErased($erasedAt, $erasedAt, $erasedAt), 'same second counts as before');
        static::assertFalse(ErasureGuard::isErased($erasedAt, $after, null), 'new account after the erasure');
        static::assertFalse(ErasureGuard::isErased($erasedAt, $before, $after), 'newsletter consent after the erasure');
    }

    public function testReadsTheAddressOfEveryPayloadShape(): void
    {
        static::assertSame('anna@example.com', ErasureGuard::email(['contact' => ['email' => ' Anna@Example.com']]));
        static::assertSame('b@example.com', ErasureGuard::email(['connectionid' => 1, 'email' => 'b@example.com']));
        static::assertSame('c@example.com', ErasureGuard::email(['deal' => ['title' => 'x'], 'contact' => ['email' => 'c@example.com']]));
        static::assertNull(ErasureGuard::email(['product' => ['name' => 'x']]));
        static::assertNull(ErasureGuard::email(['email' => 'not-an-address']));
    }
}
