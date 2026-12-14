<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Connection\Secret;

use Mvx\ActiveCampaign\Connection\Secret\SecretCipher;
use Mvx\ActiveCampaign\Connection\Secret\SecretKey;
use Mvx\ActiveCampaign\Connection\Secret\SecretUnreadableException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecretCipher::class)]
#[CoversClass(SecretKey::class)]
final class SecretCipherTest extends TestCase
{
    private const SECRET = 'ac-token-0123456789abcdef';

    public function testRoundTrip(): void
    {
        $cipher = self::cipher('app-secret');
        $stored = $cipher->encrypt(self::SECRET, 'row-1:api_key');

        static::assertMatchesRegularExpression('/^v1:[0-9a-f]{8}:[A-Za-z0-9+\/=]+$/', $stored);
        static::assertStringNotContainsString(self::SECRET, $stored);
        static::assertSame(self::SECRET, $cipher->decrypt($stored, 'row-1:api_key'));
        static::assertNotSame($stored, $cipher->encrypt(self::SECRET, 'row-1:api_key'), 'nonce must be random');
    }

    public function testCiphertextIsBoundToRowAndField(): void
    {
        $cipher = self::cipher('app-secret');
        $stored = $cipher->encrypt(self::SECRET, 'row-1:api_key');

        $this->expectException(SecretUnreadableException::class);
        $cipher->decrypt($stored, 'row-2:api_key');
    }

    public function testTamperedCiphertextIsRejected(): void
    {
        $cipher = self::cipher('app-secret');
        $stored = $cipher->encrypt(self::SECRET, 'aad');
        $raw = (string) base64_decode(substr($stored, 12), true);
        $raw[30] = $raw[30] === 'a' ? 'b' : 'a';

        $this->expectException(SecretUnreadableException::class);
        $cipher->decrypt(substr($stored, 0, 12) . base64_encode($raw), 'aad');
    }

    public function testChangedKeyIsDetected(): void
    {
        $stored = self::cipher('old-app-secret')->encrypt(self::SECRET, 'aad');

        $this->expectException(SecretUnreadableException::class);
        $this->expectExceptionMessage('another key');
        self::cipher('new-app-secret')->decrypt($stored, 'aad');
    }

    public function testUnknownFormatIsRejected(): void
    {
        $this->expectException(SecretUnreadableException::class);
        self::cipher('app-secret')->decrypt('plain-token', 'aad');
    }

    public function testEnvironmentKeyWinsOverAppSecret(): void
    {
        $envKey = base64_encode(str_repeat("\x01", 32));
        $withEnv = SecretKey::fromConfiguration($envKey, 'app-secret');

        static::assertSame(str_repeat("\x01", 32), $withEnv->bytes());
        static::assertNotSame($withEnv->id(), SecretKey::fromConfiguration(null, 'app-secret')->id());
        static::assertSame(SecretKey::fromConfiguration('', 'app-secret')->id(), SecretKey::fromConfiguration(null, 'app-secret')->id());
        static::assertStringNotContainsString(str_repeat("\x01", 32), print_r($withEnv, true));
    }

    public function testInvalidEnvironmentKeyIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SecretKey::fromConfiguration(base64_encode('too short'), 'app-secret');
    }

    private static function cipher(string $appSecret): SecretCipher
    {
        return new SecretCipher(SecretKey::fromConfiguration(null, $appSecret));
    }
}
