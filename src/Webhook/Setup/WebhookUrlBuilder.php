<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Setup;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * URLs of the webhook endpoint. The base URL is the plugin setting webhookBaseUrl (proxies,
 * tunnels), else APP_URL. Every URL contains /mvx-active-campaign/webhook/<connection id>, the
 * contract the cleanup uses to find exactly the webhooks of a connection.
 */
final readonly class WebhookUrlBuilder
{
    public const PATH = '/mvx-active-campaign/webhook/';

    public function __construct(
        private SystemConfigService $systemConfig,
        #[Autowire('%env(default::APP_URL)%')]
        private ?string $appUrl = null,
    ) {
    }

    public function baseUrl(): ?string
    {
        $configured = trim($this->systemConfig->getString(ConfigKey::WEBHOOK_BASE_URL));
        $base = $configured !== '' ? $configured : trim((string) $this->appUrl);

        return $base === '' ? null : rtrim($base, '/');
    }

    public function url(string $baseUrl, string $connectionId, #[\SensitiveParameter] string $token): string
    {
        return rtrim($baseUrl, '/') . '/api' . self::PATH . strtolower($connectionId) . '/' . $token;
    }

    public static function isOfConnection(string $url, string $connectionId): bool
    {
        return str_contains(strtolower($url), self::PATH . strtolower($connectionId));
    }

    /**
     * Connection id of a URL that follows the contract, or null.
     */
    public static function connectionIdOf(string $url): ?string
    {
        return preg_match('#' . preg_quote(self::PATH, '#') . '([0-9a-f]{32})(?:/|$)#i', $url, $match) === 1 ? strtolower($match[1]) : null;
    }

    /**
     * The URL without its token, for the administration.
     */
    public static function masked(string $url): string
    {
        return (string) preg_replace('#(' . preg_quote(self::PATH, '#') . '[0-9a-f]{32}/).+$#i', '$1***', $url);
    }

    /**
     * Why ActiveCampaign probably cannot call the base URL: "missing", "not_https" or "local", else
     * null.
     */
    public static function warning(?string $baseUrl): ?string
    {
        if ($baseUrl === null) {
            return 'missing';
        }
        $host = strtolower((string) parse_url($baseUrl, \PHP_URL_HOST));
        if (!str_starts_with(strtolower($baseUrl), 'https://')) {
            return 'not_https';
        }
        $privateIp = filter_var($host, \FILTER_VALIDATE_IP) !== false
            && filter_var($host, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE) === false;
        if ($privateIp || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            return 'local';
        }

        return null;
    }
}
