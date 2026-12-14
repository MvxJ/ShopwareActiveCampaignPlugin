<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Http\RetryPolicy;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Builds the API layer with fakes: MockHttpClient, in-memory cache and lock, a mock clock (sleeps
 * advance it instantly) and a Monolog TestHandler.
 */
final class ApiTestEnvironment
{
    public const URL = 'https://example.api-us1.com';

    public const TOKEN = 'secret-token-1234567890abcdef';

    public readonly MockClock $clock;

    public readonly TestHandler $logs;

    public readonly ArrayAdapter $pool;

    public readonly CooldownRegistry $cooldowns;

    public readonly AccountRateLimiter $rateLimiter;

    public readonly MockHttpClient $http;

    public readonly ApiLogger $logger;

    /** @var list<array{method: string, url: string, options: array<mixed>, time: float}> */
    public array $requests = [];

    /** @var list<ResponseInterface> */
    private array $queue = [];

    private ?MockResponse $fallback = null;

    /** @var (\Closure(mixed): MockResponse)|null */
    private ?\Closure $responder = null;

    public function __construct(bool $debugLogging = false, bool $logPayloads = false)
    {
        $this->clock = new MockClock('2026-12-14 12:00:00');
        $this->logs = new TestHandler();
        $this->pool = new ArrayAdapter();
        $this->cooldowns = new CooldownRegistry($this->pool, $this->clock);
        $this->rateLimiter = new AccountRateLimiter($this->pool, new LockFactory(new InMemoryStore()), $this->clock, $this->cooldowns);
        $this->http = new MockHttpClient(function (string $method, string $url, array $options): ResponseInterface {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options, 'time' => (float) $this->clock->now()->format('U.u')];
            $next = array_shift($this->queue)
                ?? ($this->responder !== null ? ($this->responder)(json_decode(\is_string($options['body'] ?? null) ? $options['body'] : 'null', true)) : null)
                ?? ($this->fallback !== null ? clone $this->fallback : null);

            return $next ?? throw new \LogicException('No mock response left for ' . $method . ' ' . $url);
        });

        $config = new ModuleConfig(new StaticSystemConfigService([
            ConfigKey::DEBUG_LOGGING => $debugLogging,
            ConfigKey::LOG_PAYLOADS => $logPayloads,
        ]));
        $this->logger = new ApiLogger(new Logger('activecampaign', [$this->logs]), new Redactor(), $config);
    }

    public function queue(ResponseInterface ...$responses): self
    {
        array_push($this->queue, ...$responses);

        return $this;
    }

    /**
     * Answers from the decoded request body once the queue is empty.
     *
     * @param \Closure(mixed): MockResponse $responder
     */
    public function respondWith(\Closure $responder): self
    {
        $this->responder = $responder;

        return $this;
    }

    /**
     * Response returned once the queue is empty.
     */
    public function always(MockResponse $response): self
    {
        $this->fallback = $response;

        return $this;
    }

    /**
     * @param array<mixed>|string $body
     * @param array<string, string> $headers
     */
    public static function json(array|string $body, int $status = 200, array $headers = []): MockResponse
    {
        return new MockResponse(\is_string($body) ? $body : json_encode($body, \JSON_THROW_ON_ERROR), [
            'http_code' => $status,
            'response_headers' => $headers + ['content-type' => 'application/json'],
        ]);
    }

    /**
     * @return array<mixed>
     */
    public static function fixture(string $name): array
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/' . $name . '.json'), true, 512, \JSON_THROW_ON_ERROR);
        \assert(\is_array($data));

        return $data;
    }

    public function factory(RetryPolicy $retryPolicy = new RetryPolicy()): ActiveCampaignClientFactory
    {
        return new ActiveCampaignClientFactory($this->http, $this->rateLimiter, $this->cooldowns, $this->logger, $this->clock, $retryPolicy);
    }

    public function credentials(): ConnectionCredentials
    {
        return ConnectionCredentials::fromStrings(self::URL, self::TOKEN);
    }

    public function client(): ActiveCampaignClient
    {
        return $this->factory()->create($this->credentials());
    }

    public function rest(): RestClient
    {
        return $this->client()->rest();
    }

    /**
     * @return array<mixed>|null decoded JSON body of request $index
     */
    public function requestBody(int $index = 0): ?array
    {
        $body = $this->requests[$index]['options']['body'] ?? null;
        if (!\is_string($body) || $body === '') {
            return null;
        }

        $data = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);

        return \is_array($data) ? $data : null;
    }

    public function allLogs(): string
    {
        return json_encode(array_map(static fn ($record): array => $record->toArray(), $this->logs->getRecords()), \JSON_THROW_ON_ERROR);
    }
}
