<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Http;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Exception\AuthenticationException;
use Mvx\ActiveCampaign\Api\Exception\ClientErrorException;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\PayloadTooLargeException;
use Mvx\ActiveCampaign\Api\Exception\PaymentRequiredException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Logging\Redactor;

/**
 * Turns an unsuccessful HTTP response into a typed exception. Error bodies may be
 * {"errors":[{"title":...}]}, {"message":...}, empty or not JSON at all.
 */
final readonly class ErrorMapper
{
    private const MAX_TITLES = 10;

    public function __construct(
        private Redactor $redactor = new Redactor(),
    ) {
    }

    /**
     * @param list<string> $secrets values to remove from the error titles
     */
    public function map(
        int $statusCode,
        string $body,
        ?string $retryAfterHeader,
        string $method,
        string $path,
        \DateTimeImmutable $now,
        array $secrets = [],
    ): ActiveCampaignApiException {
        $titles = array_map(
            fn (string $title): string => $this->redactor->redactString($title, $secrets),
            self::errorTitles($body),
        );

        $message = \sprintf('ActiveCampaign API %s %s failed with HTTP %d', $method, $path, $statusCode);
        if ($titles !== []) {
            $message .= ': ' . implode('; ', $titles);
        }

        $args = [$message, $statusCode, $method, $path, $titles];

        return match (true) {
            $statusCode === 429 => new RateLimitedException($message, RetryAfterParser::parse($retryAfterHeader, $now), $statusCode, $method, $path, $titles),
            $statusCode === 408, $statusCode >= 500 => new ServerErrorException(...$args),
            $statusCode === 401, $statusCode === 403 => new AuthenticationException(...$args),
            $statusCode === 402 => new PaymentRequiredException(...$args),
            $statusCode === 404 => new NotFoundException(...$args),
            $statusCode === 413 => new PayloadTooLargeException(...$args),
            $statusCode === 422 => new ValidationException(...$args),
            default => new ClientErrorException(...$args),
        };
    }

    /**
     * @return list<string>
     */
    public static function errorTitles(string $body): array
    {
        try {
            $data = json_decode($body, true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        if (!\is_array($data)) {
            return [];
        }

        $json = new JsonObject($data);
        $titles = [];
        foreach ($json->objects('errors') as $error) {
            $title = $error->nullableString('title') ?? $error->nullableString('message') ?? $error->nullableString('detail');
            if ($title !== null) {
                $source = $error->object('source')->nullableString('pointer');
                $titles[] = $source !== null ? $title . ' (' . $source . ')' : $title;
            }
        }

        foreach (['message', 'error'] as $key) {
            $message = $json->nullableString($key);
            if ($message !== null && $message !== '') {
                $titles[] = $message;
            }
        }

        return \array_slice($titles, 0, self::MAX_TITLES);
    }
}
