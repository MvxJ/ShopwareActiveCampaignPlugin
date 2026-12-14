<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Http\RetryPolicy;
use Mvx\ActiveCampaign\Api\Http\Transport;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Creates a client for one ActiveCampaign connection. Clients are cheap and stateless; all shared
 * state (rate limit, cooldown) lives in the cache pool.
 */
final readonly class ActiveCampaignClientFactory
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private AccountRateLimiter $rateLimiter,
        private CooldownRegistry $cooldowns,
        private ApiLogger $logger,
        private ClockInterface $clock,
        private RetryPolicy $retryPolicy = new RetryPolicy(),
        private float $timeoutSeconds = 30.0,
    ) {
    }

    public function create(ConnectionCredentials $credentials): ActiveCampaignClient
    {
        return new ActiveCampaignClient(new RestClient($this->transport($credentials)));
    }

    public function transport(ConnectionCredentials $credentials): Transport
    {
        return new Transport(
            $this->httpClient,
            $credentials,
            $this->rateLimiter,
            $this->cooldowns,
            $this->logger,
            $this->clock,
            $this->retryPolicy,
            $this->timeoutSeconds,
        );
    }
}
