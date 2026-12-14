<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\EventTracking;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Exception\ClientErrorException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Exception\TransportException;
use Mvx\ActiveCampaign\Api\Http\ApiRequest;
use Mvx\ActiveCampaign\Api\Http\HttpMethod;
use Mvx\ActiveCampaign\Api\Http\RetryAfterParser;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Event tracking endpoint (https://trackcmp.net/event, form encoded, not the v3 API). It needs the
 * account's tracking id (actid) and event key; the contact must already exist in ActiveCampaign.
 * Requests are spaced per actid with the account rate limiter (own key, the limit of this endpoint
 * is not documented). The request is not repeated inline: the caller retries through the queue.
 *
 * @todo sandbox answer for an unknown contact, an unknown event name and a wrong key (assumed: HTTP
 *       200 with success 0)
 */
final readonly class EventTrackingClient
{
    public const URL = 'https://trackcmp.net/event';
    public const MAX_EVENT_LENGTH = 32;
    public const MAX_DATA_LENGTH = 255;

    public function __construct(
        private HttpClientInterface $httpClient,
        private AccountRateLimiter $rateLimiter,
        private ApiLogger $logger,
        private ClockInterface $clock,
        private float $timeoutSeconds = 10.0,
    ) {
    }

    /**
     * @throws ActiveCampaignApiException retryable for 429, 5xx and network errors, permanent otherwise
     */
    public function track(
        string $actid,
        #[\SensitiveParameter]
        string $eventKey,
        string $event,
        ?string $eventData,
        #[\SensitiveParameter]
        string $email,
    ): void {
        $form = [
            'actid' => $actid,
            'key' => $eventKey,
            'event' => mb_substr($event, 0, self::MAX_EVENT_LENGTH),
            'visit' => json_encode(['email' => $email], \JSON_THROW_ON_ERROR),
        ];
        if ($eventData !== null && $eventData !== '') {
            $form['eventdata'] = mb_substr($eventData, 0, self::MAX_DATA_LENGTH);
        }

        // logged without the key and the e-mail
        $logRequest = new ApiRequest(HttpMethod::Post, 'event', [], ['actid' => $actid, 'event' => $form['event'], 'eventdata' => $form['eventdata'] ?? null]);
        $accountKey = 'trackcmp:' . $actid;
        $this->rateLimiter->acquire($accountKey);
        $started = microtime(true);
        $body = null;

        try {
            $response = $this->httpClient->request('POST', self::URL, [
                'body' => $form,
                'headers' => ['Accept' => 'application/json'],
                'timeout' => $this->timeoutSeconds,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
            $headers = $response->getHeaders(false);
            $body = $response->getContent(false);
            $data = json_decode($body, true);
            $data = \is_array($data) ? $data : [];

            if ($status >= 200 && $status < 300 && \in_array($data['success'] ?? null, [1, '1', true], true)) {
                $this->logger->success($accountKey, $logRequest, $status, self::since($started), 1, null, [], $eventKey);

                return;
            }

            $exception = match (true) {
                $status === 429 => new RateLimitedException('ActiveCampaign event tracking: rate limited', RetryAfterParser::parse($headers['retry-after'][0] ?? null, $this->clock->now()), 429, 'POST', '/event'),
                $status >= 500 => new ServerErrorException(\sprintf('ActiveCampaign event tracking: HTTP %d', $status), $status, 'POST', '/event'),
                default => new ClientErrorException(
                    \sprintf('ActiveCampaign event tracking rejected the event (HTTP %d): %s', $status, self::message($data)),
                    $status,
                    'POST',
                    '/event',
                ),
            };
        } catch (TransportExceptionInterface $e) {
            $exception = new TransportException('ActiveCampaign event tracking: no response', null, 'POST', '/event', [], $e);
        }

        $this->logger->failure($accountKey, $logRequest, $exception, self::since($started), 1, $exception->isRetryable(), null, $eventKey);

        throw $exception;
    }

    /**
     * @param array<mixed> $data
     */
    private static function message(array $data): string
    {
        $message = $data['message'] ?? 'success 0';

        return \is_string($message) ? mb_substr($message, 0, 200) : 'success 0';
    }

    private static function since(float $started): float
    {
        return (microtime(true) - $started) * 1000;
    }
}
