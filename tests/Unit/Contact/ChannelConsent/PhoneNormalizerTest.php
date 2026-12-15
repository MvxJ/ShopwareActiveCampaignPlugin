<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Contact\ChannelConsent;

use Mvx\ActiveCampaign\Contact\Phone\CallingCodes;
use Mvx\ActiveCampaign\Contact\Phone\PhoneNormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PhoneNormalizer::class)]
#[CoversClass(CallingCodes::class)]
final class PhoneNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{0: ?string, 1: ?string, 2: ?string}>
     */
    public static function numbers(): iterable
    {
        yield 'Polish national with spaces' => ['600 123 456', 'PL', '+48600123456'];
        yield 'Polish with 00' => ['0048 600 123 456', 'PL', '+48600123456'];
        yield 'Polish with +' => ['+48 600-123-456', 'PL', '+48600123456'];
        yield 'Polish calling code without + is not doubled' => ['48600123456', 'PL', '+48600123456'];
        yield 'German mobile drops the trunk 0' => ['0151 2345678', 'DE', '+491512345678'];
        yield 'German landline with brackets and slash' => ['(030) 1234/5678', 'DE', '+493012345678'];
        yield 'Italian landline keeps the 0' => ['06 1234 5678', 'IT', '+390612345678'];
        yield 'Italian with calling code keeps the 0' => ['39 06 1234 5678', 'IT', '+390612345678'];
        yield 'British mobile' => ['07700 900123', 'GB', '+447700900123'];
        yield 'US with dots and extension' => ['555.123.4567 ext. 12', 'US', '+15551234567'];
        yield 'US with trunk 1' => ['1 (555) 123-4567', 'us', '+15551234567'];
        yield 'Hungarian trunk 06' => ['06 30 123 4567', 'HU', '+36301234567'];
        yield 'Austrian' => ['0664 1234567', 'AT', '+436641234567'];
        yield 'French' => ['06 12 34 56 78', 'FR', '+33612345678'];
        yield 'international number ignores the country' => ['+41 79 123 45 67', 'PL', '+41791234567'];
        yield 'international number without country' => ['+48600123456', null, '+48600123456'];
        yield 'national number without country' => ['600 123 456', null, null];
        yield 'unknown country' => ['600 123 456', 'XX', null];
        yield 'too short' => ['12345', 'PL', null];
        yield 'too long' => ['6001234567890', 'PL', null];
        yield 'letters' => ['call me', 'PL', null];
        yield 'letters inside' => ['600 ABC 456', 'PL', null];
        yield 'plus in the middle' => ['600+123456', 'PL', null];
        yield 'international too short' => ['+4860012', 'PL', null];
        yield 'international with leading zero' => ['+0600123456', 'PL', null];
        yield 'empty' => ['  ', 'PL', null];
        yield 'null' => [null, 'PL', null];
    }

    #[DataProvider('numbers')]
    public function testNormalizesToE164(?string $raw, ?string $country, ?string $expected): void
    {
        static::assertSame($expected, (new PhoneNormalizer(false))->normalize($raw, $country));
    }

    public function testCallingCodes(): void
    {
        static::assertSame(['code' => '48', 'min' => 9, 'max' => 9], CallingCodes::find('pl'));
        static::assertNull(CallingCodes::find(null));
        static::assertTrue(CallingCodes::keepsZero('SM'));
        static::assertSame('06', CallingCodes::trunk('HU'));
        static::assertFalse(CallingCodes::isKnown('XX'));
    }
}
