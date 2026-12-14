<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Http;

use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Exception\InvalidResponseException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\RetryableApiException;
use Mvx\ActiveCampaign\Api\Exception\TransportException;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The only code path that sends HTTP requests to ActiveCampaign: rate limit, send, map errors,
 * retry and log. One instance per connection.
 */
final readonly class Transport
{
    private ErrorMapper $errorMapper;

    private Redactor $redactor;

    public function __construct(
        private HttpClientInterface $httpClient,
        private ConnectionCredentials $credentials,
        private AccountRateLimiter $rateLimiter,
        private CooldownRegistry $cooldowns,
        private ApiLogger $logger,
        private ClockInterface $clock,
        private RetryPolicy $retryPolicy = new RetryPolicy(),
        private float $timeoutSeconds = 30.0,
    ) {
        $this->redactor = new Redactor();
        $this->errorMapper = new ErrorMapper($this->redactor);
    }

    public function accountKey(): string
    {
        return $this->credentials->baseUrl->accountKey();
    }

    /**
     * @throws ActiveCampaignApiException
     */
    public function send(ApiRequest $request): ApiResponse
    {
        $accountKey = $this->accountKey();
        $attempt = 0;
        $rateLimitRetries = 0;

        while (true) {
            ++$attempt;
            $this->rateLimiter->acquire($accountKey, $request->bucket);

            $started = microtime(true);
            $body = null;

            try {
                $response = $this->httpClient->request($request->method->value, $this->credentials->baseUrl->restUrl($request->path), $this->options($request));
                $statusCode = $response->getStatusCode();
                $headers = $response->getHeaders(false);
                $body = $response->getContent(false);
                $durationMs = (microtime(true) - $started) * 1000;

                if ($statusCode >= 200 && $statusCode < 300) {
                    $data = $this->decode($body, $request);
                    $remaining = isset($headers['ratelimit-remaining'][0]) ? (int) $headers['ratelimit-remaining'][0] : null;
                    $this->logger->success($accountKey, $request, $statusCode, $durationMs, $attempt, $remaining, $data, $this->credentials->apiToken);

                    return new ApiResponse($statusCode, $data, $remaining);
                }

                $exception = $this->errorMapper->map(
                    $statusCode,
                    $body,
                    $headers['retry-after'][0] ?? null,
                    $request->method->value,
                    $request->normalizedPath(),
                    $this->clock->now(),
                    [$this->credentials->apiToken],
                );
            } catch (TransportExceptionInterface $e) {
                $durationMs = (microtime(true) - $started) * 1000;
                $exception = new TransportException(
                    \sprintf('ActiveCampaign API %s %s: no response (%s)', $request->method->value, $request->normalizedPath(), $this->redactor->redactString($e->getMessage(), [$this->credentials->apiToken])),
                    null,
                    $request->method->value,
                    $request->normalizedPath(),
                    [],
                    $e,
                );
            } catch (InvalidResponseException $e) {
                $this->logger->failure($accountKey, $request, $e, (microtime(true) - $started) * 1000, $attempt, false, $body, $this->credentials->apiToken);

                throw $e;
            }

            if ($exception instanceof RateLimitedException) {
                $this->cooldowns->pause($accountKey, $exception->retryAfterSeconds());
            }

            $retry = $this->shouldRetry($exception, $request, $attempt, $rateLimitRetries);
            $this->logger->failure($accountKey, $request, $exception, $durationMs, $attempt, $retry, $body, $this->credentials->apiToken);

            if (!$retry) {
                throw $exception;
            }

            if ($exception instanceof RateLimitedException) {
                // the shared cooldown makes the next acquire() wait for Retry-After
                ++$rateLimitRetries;
            } else {
                $this->clock->sleep($this->retryPolicy->delaySeconds($attempt));
            }
        }
    }

    private function shouldRetry(ActiveCampaignApiException $exception, ApiRequest $request, int $attempt, int $rateLimitRetries): bool
    {
        if (!$exception instanceof RetryableApiException || $attempt >= $this->retryPolicy->maxAttempts) {
            return false;
        }

        if ($exception instanceof RateLimitedException) {
            // a 429 means the request was not processed, so even a plain POST may be repeated
            return $rateLimitRetries === 0
                && $exception->retryAfterSeconds() <= $this->retryPolicy->maxInlineRetryAfterSeconds;
        }

        // a 5xx or a lost connection may have been processed: repeat only what is safe to repeat
        return $request->isIdempotent();
    }

    /**
     * @return array<string, mixed>
     */
    private function options(ApiRequest $request): array
    {
        $options = [
            'headers' => [
                'Api-Token' => $this->credentials->apiToken,
                'Accept' => 'application/json',
            ],
            'timeout' => $this->timeoutSeconds,
            'max_redirects' => 0,
        ];

        if ($request->query !== []) {
            $options['query'] = $request->query;
        }

        if ($request->body !== null) {
            $options['json'] = $request->body;
        }

        return $options;
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $body, ApiRequest $request): array
    {
        if (trim($body) === '') {
            return [];
        }

        try {
            $data = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidResponseException(
                \sprintf('ActiveCampaign API %s %s returned a body that is not JSON.', $request->method->value, $request->normalizedPath()),
                null,
                $request->method->value,
                $request->normalizedPath(),
                [],
                $e,
            );
        }

        return \is_array($data) ? $data : [];
    }
}
