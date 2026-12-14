<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Signature of the recovery link of an abandoned cart: base64url HMAC-SHA256 over the cart id, its
 * connection and its creation time, with a key derived from APP_SECRET. The link restores the cart
 * content only; it never logs anybody in. It is valid while the cart row exists and for
 * `abandoned_cart_link_days` after the cart was created.
 */
final readonly class CartRecoverySigner
{
    public const PATH = '/mvx-active-campaign/cart/recover/';

    private string $key;

    public function __construct(
        #[Autowire('%kernel.secret%')]
        string $secret,
    ) {
        $this->key = hash_hmac('sha256', 'mvx_active_campaign.cart_recovery', $secret, true);
    }

    public function sign(CartRecord $cart): string
    {
        $data = implode('|', ['cart', $cart->id, $cart->connectionId, $cart->createdAt->format('Y-m-d\TH:i:s.v')]);

        return rtrim(strtr(base64_encode(hash_hmac('sha256', $data, $this->key, true)), '+/', '-_'), '=');
    }

    public function url(CartRecord $cart, string $baseUrl): string
    {
        return rtrim($baseUrl, '/') . self::PATH . $cart->id . '/' . $this->sign($cart);
    }

    public function verify(CartRecord $cart, string $signature, int $linkDays, \DateTimeImmutable $now): bool
    {
        if ($cart->createdAt->modify('+' . $linkDays . ' days') < $now) {
            return false;
        }

        return hash_equals($this->sign($cart), $signature);
    }
}
