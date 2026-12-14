<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Connection;

use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Fake ActiveCampaign behind the MockHttpClient of the test environment (services_test.php).
 * Every account (API host) accepts exactly one token; requests are recorded.
 */
final class FakeActiveCampaign
{
    /** @var list<array{method: string, host: string, path: string, token: ?string, body: ?string}> */
    public array $requests = [];

    /** @var array<string, string> host => token */
    private array $accounts = [];

    /** @var array<string, MockResponse> "METHOD path" => response */
    private array $overrides = [];

    private int $nextConnectionId = 100;

    public static function install(ContainerInterface $container): self
    {
        $client = $container->get('mvx_active_campaign.http_client');
        if (!$client instanceof MockHttpClient) {
            throw new \LogicException('The test environment must use a MockHttpClient for ActiveCampaign.');
        }

        $fake = new self();
        $client->setResponseFactory($fake->respond(...));

        return $fake;
    }

    public function account(string $host, string $token): self
    {
        $this->accounts[$host] = $token;

        return $this;
    }

    public function override(string $method, string $path, MockResponse $response): self
    {
        $this->overrides[$method . ' ' . $path] = $response;

        return $this;
    }

    /**
     * @return list<array{method: string, host: string, path: string, token: ?string, body: ?string}>
     */
    public function requestsTo(string $host): array
    {
        return array_values(array_filter($this->requests, static fn (array $request): bool => $request['host'] === $host));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function respond(string $method, string $url, array $options): MockResponse
    {
        $host = (string) parse_url($url, \PHP_URL_HOST);
        $path = (string) preg_replace('#^/api/3/#', '', (string) parse_url($url, \PHP_URL_PATH));
        $headers = \is_array($options['normalized_headers'] ?? null) ? $options['normalized_headers'] : [];
        $header = \is_array($headers['api-token'] ?? null) ? ($headers['api-token'][0] ?? null) : null;
        $token = \is_string($header) ? trim(substr($header, \strlen('Api-Token:'))) : null;
        $body = isset($options['body']) && \is_string($options['body']) ? $options['body'] : null;

        $this->requests[] = ['method' => $method, 'host' => $host, 'path' => $path, 'token' => $token, 'body' => $body];

        if (isset($this->overrides[$method . ' ' . $path])) {
            return clone $this->overrides[$method . ' ' . $path];
        }

        if (!isset($this->accounts[$host]) || $this->accounts[$host] !== $token) {
            return self::json(['message' => 'You are not authorized to access this resource'], 403);
        }

        return match (true) {
            $method === 'GET' && $path === 'users/me' => self::json(['user' => ['id' => '1', 'username' => 'admin', 'email' => 'admin@' . $host]]),
            $method === 'GET' && $path === 'settings/account' => self::json(['account' => ['account' => 'shop.activehosted.com', 'name' => 'Account ' . $host]]),
            $method === 'GET' && $path === 'connections' => self::json(['connections' => [], 'meta' => ['total' => '0']]),
            $method === 'GET' && $path === 'customObjects/schemas' => self::json(['schemas' => [], 'meta' => ['total' => 0]]),
            $method === 'POST' && $path === 'connections' => $this->createdConnection($body),
            $method === 'DELETE' && str_starts_with($path, 'connections/') => self::json([]),
            default => self::json(['message' => 'No Result found'], 404),
        };
    }

    /**
     * @param array<mixed> $body
     */
    public static function json(array $body, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), [
            'http_code' => $status,
            'response_headers' => ['content-type' => 'application/json'],
        ]);
    }

    private function createdConnection(?string $body): MockResponse
    {
        $data = json_decode((string) $body, true);
        $connection = \is_array($data) && \is_array($data['connection'] ?? null) ? $data['connection'] : [];

        return self::json(['connection' => $connection + ['id' => (string) $this->nextConnectionId++, 'status' => 1, 'syncStatus' => 0]], 201);
    }
}
