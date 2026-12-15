<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Signed link that cancels one alert without a login (%SW_ALERT_UNSUBSCRIBE_URL% in the e-mail).
 * HMAC of the alert id with a key derived from the kernel secret.
 */
final readonly class UnsubscribeSigner
{
    public const PATH = '/mvx-active-campaign/product-alert/unsubscribe/';

    private string $key;

    public function __construct(
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        string $secret,
    ) {
        $this->key = hash_hmac('sha256', 'mvx_active_campaign.product_alert_unsubscribe', $secret, true);
    }

    public function sign(string $alertId): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'alert|' . strtolower($alertId), $this->key, true)), '+/', '-_'), '=');
    }

    public function verify(string $alertId, string $signature): bool
    {
        return $signature !== '' && hash_equals($this->sign($alertId), $signature);
    }

    public function url(string $alertId, string $baseUrl): string
    {
        return rtrim($baseUrl, '/') . self::PATH . strtolower($alertId) . '/' . $this->sign($alertId);
    }
}
