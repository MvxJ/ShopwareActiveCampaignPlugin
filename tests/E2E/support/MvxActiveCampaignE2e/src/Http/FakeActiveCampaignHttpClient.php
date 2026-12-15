<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\E2E\Support\MvxActiveCampaignE2e\Http;

use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Sends requests to ActiveCampaign hosts (account API, trackcmp.net) to the fake server instead and
 * passes the original host in X-Fake-Host: the fake keys its accounts by host. Other requests are
 * left alone.
 */
final class FakeActiveCampaignHttpClient implements HttpClientInterface
{
    use DecoratorTrait;

    public function __construct(HttpClientInterface $client, private readonly string $fakeUrl)
    {
        $this->client = $client;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $host = (string) parse_url($url, \PHP_URL_HOST);
        if (preg_match('/(\.api-us1\.com|\.activehosted\.com|^trackcmp\.net)$/', $host) === 1) {
            $path = (string) parse_url($url, \PHP_URL_PATH);
            $query = parse_url($url, \PHP_URL_QUERY);
            $url = rtrim($this->fakeUrl, '/') . $path . (\is_string($query) ? '?' . $query : '');
            $headers = \is_array($options['headers'] ?? null) ? $options['headers'] : [];
            $options['headers'] = $headers + ['X-Fake-Host' => $host];
        }

        return $this->client->request($method, $url, $options);
    }
}
