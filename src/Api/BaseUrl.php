<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api;

use Mvx\ActiveCampaign\Api\Exception\InvalidCredentialsConfigurationException;

/**
 * The API URL of an ActiveCampaign account, e.g. https://example.api-us1.com. Any path is dropped;
 * REST calls go to <url>/api/3/<path>.
 */
final readonly class BaseUrl
{
    private function __construct(
        private string $origin,
    ) {
    }

    public static function fromString(string $url): self
    {
        $url = trim($url);
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidCredentialsConfigurationException('The API URL must be an absolute URL such as https://<account>.api-us1.com.');
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw new InvalidCredentialsConfigurationException('The API URL must use https.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidCredentialsConfigurationException('The API URL must not contain credentials.');
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        if ($host === 'localhost' || filter_var(trim($host, '[]'), \FILTER_VALIDATE_IP) !== false || !str_contains($host, '.')) {
            throw new InvalidCredentialsConfigurationException('The API URL must use the host name of the ActiveCampaign account.');
        }

        if (str_ends_with($host, '.activehosted.com')) {
            throw new InvalidCredentialsConfigurationException(
                'This is the address of the ActiveCampaign application, not of its API. Copy the API URL from Settings > Developer in ActiveCampaign (e.g. https://<account>.api-us1.com).',
            );
        }

        $port = isset($parts['port']) && $parts['port'] !== 443 ? ':' . $parts['port'] : '';

        return new self('https://' . $host . $port);
    }

    /**
     * Identifies the ActiveCampaign account: connections with the same API host share one rate limit.
     */
    public function accountKey(): string
    {
        return substr($this->origin, \strlen('https://'));
    }

    public function restUrl(string $path): string
    {
        return $this->origin . '/api/3/' . ltrim($path, '/');
    }

    public function graphQlUrl(): string
    {
        return $this->restUrl('ecom/graphql');
    }

    public function toString(): string
    {
        return $this->origin;
    }
}
