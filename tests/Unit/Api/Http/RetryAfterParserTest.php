<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\Http;

use Mvx\ActiveCampaign\Api\Http\RetryAfterParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RetryAfterParser::class)]
final class RetryAfterParserTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, int}>
     */
    public static function headers(): iterable
    {
        yield 'missing' => [null, 1];
        yield 'empty' => ['', 1];
        yield 'seconds' => ['30', 30];
        yield 'fraction' => ['1.2', 2];
        yield 'zero' => ['0', 1];
        yield 'capped' => ['3600', 300];
        yield 'http date' => ['Mon, 14 Dec 2026 12:00:20 GMT', 20];
        yield 'date in the past' => ['Mon, 14 Dec 2026 11:00:00 GMT', 1];
        yield 'garbage' => ['soon', 1];
    }

    #[DataProvider('headers')]
    public function testParses(?string $header, int $expected): void
    {
        static::assertSame($expected, RetryAfterParser::parse($header, new \DateTimeImmutable('2026-12-14 12:00:00 UTC')));
    }
}
