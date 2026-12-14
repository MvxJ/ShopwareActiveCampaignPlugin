<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Exception\AuthenticationException;
use Mvx\ActiveCampaign\Api\Exception\FeatureUnavailableException;
use Mvx\ActiveCampaign\Api\Exception\PaymentRequiredException;
use Mvx\ActiveCampaign\Api\Exception\PermanentApiException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\RetryableApiException;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;

/**
 * Maps errors of builders, writers and the API layer to a FailureOutcome. Database errors are not
 * classified: handlers rethrow them so that Messenger retries the whole message.
 */
final class FailureClassifier
{
    public const FEATURE_UNAVAILABLE = 'feature_unavailable';

    public function classify(\Throwable $error): Failure
    {
        return match (true) {
            $error instanceof RateLimitedException => new Failure(FailureOutcome::RateLimited, 'rate_limited', $error->getMessage(), max(1, $error->retryAfterSeconds()), $error),
            // before AuthenticationException: a plan without the feature, not a rejected API key
            $error instanceof FeatureUnavailableException => new Failure(FailureOutcome::GiveUp, self::FEATURE_UNAVAILABLE, $error->getMessage(), null, $error),
            $error instanceof AuthenticationException => new Failure(FailureOutcome::AccountBlocked, 'authentication', $error->getMessage(), null, $error),
            $error instanceof PaymentRequiredException => new Failure(FailureOutcome::AccountBlocked, 'payment_required', $error->getMessage(), null, $error),
            $error instanceof RetryableApiException => new Failure(FailureOutcome::Retry, self::apiCode($error, 'transport'), $error->getMessage(), $error->retryAfterSeconds(), $error),
            $error instanceof PermanentApiException => new Failure(FailureOutcome::GiveUp, self::apiCode($error, 'invalid_response'), $error->getMessage(), null, $error),
            $error instanceof PermanentSyncException => new Failure(FailureOutcome::GiveUp, $error->errorCode, $error->getMessage(), null, $error),
            $error instanceof ConnectionUnavailableException => new Failure(FailureOutcome::Retry, 'connection_unavailable', $error->getMessage(), null, $error),
            default => new Failure(FailureOutcome::Internal, 'internal_error', $error::class . ': ' . $error->getMessage(), null, $error),
        };
    }

    private static function apiCode(ActiveCampaignApiException $error, string $withoutStatus): string
    {
        $status = $error->getStatusCode();

        return $status === null || $status === 0 ? $withoutStatus : 'http_' . $status;
    }
}
