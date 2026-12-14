<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Ecom;

use Mvx\ActiveCampaign\Ecom\Cart\CartRecord;
use Mvx\ActiveCampaign\Ecom\Cart\CartRecoverySigner;
use Mvx\ActiveCampaign\Ecom\Cart\CartStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CartRecoverySigner::class)]
final class CartRecoverySignerTest extends TestCase
{
    public function testValidLinkWithinItsLifetime(): void
    {
        $signer = new CartRecoverySigner('secret-of-the-shop');
        $cart = self::cart();
        $signature = $signer->sign($cart);

        static::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $signature, 'base64url without padding');
        static::assertTrue($signer->verify($cart, $signature, 30, new \DateTimeImmutable('2026-12-30 10:00:00 UTC')));
        static::assertSame(
            'https://shop.test/de/mvx-active-campaign/cart/recover/' . $cart->id . '/' . $signature,
            $signer->url($cart, 'https://shop.test/de/'),
        );
    }

    public function testTamperedExpiredForeignAndOtherSecretLinksAreRejected(): void
    {
        $signer = new CartRecoverySigner('secret-of-the-shop');
        $cart = self::cart();
        $signature = $signer->sign($cart);
        $now = new \DateTimeImmutable('2026-12-20 10:00:00 UTC');

        static::assertFalse($signer->verify($cart, strtr($signature, 'AB', 'BA') . 'x', 30, $now), 'tampered');
        static::assertFalse($signer->verify($cart, $signature, 30, new \DateTimeImmutable('2027-01-14 10:00:01 UTC')), 'expired');
        static::assertFalse($signer->verify(self::cart(connectionId: 'f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0'), $signature, 30, $now), 'other connection');
        static::assertFalse($signer->verify(self::cart(id: 'a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1'), $signature, 30, $now), 'other cart');
        static::assertFalse((new CartRecoverySigner('another-secret'))->verify($cart, $signature, 30, $now), 'other shop secret');
    }

    private static function cart(string $id = '0190a1b2c3d4e5f60718293a4b5c6d7e', string $connectionId = '1190a1b2c3d4e5f60718293a4b5c6d7e'): CartRecord
    {
        $created = new \DateTimeImmutable('2026-12-15 10:00:00.123 UTC');

        return new CartRecord($id, $connectionId, 'c0', null, 'l0', 'cu', 'cs', 'token', [], CartStatus::Abandoned, '5', null, 0, $created, $created);
    }
}
