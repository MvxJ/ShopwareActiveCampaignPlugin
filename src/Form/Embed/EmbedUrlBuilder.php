<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Embed;

/**
 * Script URL of an embedded ActiveCampaign form: https://<account>.activehosted.com/f/embed.php?id=<id>.
 * The host is entered per element (the API does not document it); only activehosted.com hosts are
 * accepted, so the element can not load scripts from elsewhere. The administration suggests the
 * host from the API URL (https://<account>.api-us1.com).
 *
 * @todo sandbox the embed code of a form (assumed from the code ActiveCampaign shows for "inline" forms)
 */
final class EmbedUrlBuilder
{
    private const HOST_PATTERN = '/^[a-z0-9][a-z0-9-]{0,62}\.activehosted\.com$/';

    private function __construct()
    {
    }

    public static function normalizeHost(string $host): ?string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('#^https?://#', '', $host) ?? $host;
        $host = rtrim(explode('/', $host, 2)[0], '.');

        return preg_match(self::HOST_PATTERN, $host) === 1 ? $host : null;
    }

    public static function scriptUrl(string $host, int $formId): ?string
    {
        $host = self::normalizeHost($host);

        return $host === null || $formId <= 0 ? null : \sprintf('https://%s/f/embed.php?id=%d', $host, $formId);
    }

    /**
     * Suggested embed host for an API URL, or null when the URL does not have the usual form.
     */
    public static function suggestHost(string $apiUrl): ?string
    {
        $host = parse_url($apiUrl, \PHP_URL_HOST);
        if (!\is_string($host) || preg_match('/^([a-z0-9-]+)\.api-us\d+\.com$/i', $host, $match) !== 1) {
            return null;
        }

        return strtolower($match[1]) . '.activehosted.com';
    }
}
