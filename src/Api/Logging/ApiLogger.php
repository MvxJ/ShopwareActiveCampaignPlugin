<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Logging;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Http\ApiRequest;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Psr\Log\LoggerInterface;

/**
 * Logs every API call to the "activecampaign" Monolog channel. Headers are never logged; bodies
 * only when both "debugLogging" and "logPayloads" are on, and always redacted.
 */
final readonly class ApiLogger
{
    public function __construct(
        private LoggerInterface $logger,
        private Redactor $redactor,
        private ModuleConfig $moduleConfig,
    ) {
    }

    /**
     * @param array<mixed> $responseData
     */
    public function success(
        string $accountKey,
        ApiRequest $request,
        int $statusCode,
        float $durationMs,
        int $attempt,
        ?int $rateLimitRemaining,
        array $responseData,
        #[\SensitiveParameter]
        string $apiToken,
    ): void {
        $context = $this->baseContext($accountKey, $request, $durationMs, $attempt) + [
            'status' => $statusCode,
            'rateLimitRemaining' => $rateLimitRemaining,
        ];

        if ($this->logPayloads()) {
            $context['request'] = $this->redactor->redact($request->body, [$apiToken]);
            $context['response'] = $this->redactor->redact($responseData, [$apiToken]);
        }

        $this->logger->info('ActiveCampaign API request', $context);
    }

    public function failure(
        string $accountKey,
        ApiRequest $request,
        ActiveCampaignApiException $exception,
        float $durationMs,
        int $attempt,
        bool $willRetry,
        ?string $responseBody,
        #[\SensitiveParameter]
        string $apiToken,
    ): void {
        $context = $this->baseContext($accountKey, $request, $durationMs, $attempt) + [
            'status' => $exception->getStatusCode(),
            'error' => (new \ReflectionClass($exception))->getShortName(),
            'errorTitles' => $exception->getErrorTitles(),
            'retryAfter' => $exception->retryAfterSeconds(),
            'willRetry' => $willRetry,
        ];

        if ($this->logPayloads()) {
            $context['request'] = $this->redactor->redact($request->body, [$apiToken]);
            $context['response'] = $responseBody === null ? null : $this->redactor->redact($this->decode($responseBody), [$apiToken]);
        }

        $this->logger->warning('ActiveCampaign API request failed', $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function baseContext(string $accountKey, ApiRequest $request, float $durationMs, int $attempt): array
    {
        return [
            'account' => $accountKey,
            'method' => $request->method->value,
            'path' => $request->normalizedPath(),
            'durationMs' => round($durationMs, 1),
            'attempt' => $attempt,
        ];
    }

    private function logPayloads(): bool
    {
        return $this->moduleConfig->isDebugLogging() && $this->moduleConfig->isPayloadLogging();
    }

    private function decode(string $body): mixed
    {
        try {
            return json_decode($body, true, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return mb_substr($body, 0, 500);
        }
    }
}
