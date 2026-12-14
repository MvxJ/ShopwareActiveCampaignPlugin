<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\ConnectionTest;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Exception\AuthenticationException;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\PaymentRequiredException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\RetryableApiException;
use Mvx\ActiveCampaign\Api\Query\ListQuery;

/**
 * "Test connection": checks the token with GET /users/me, reads the account information and
 * probes which plan features are available.
 *
 * How ActiveCampaign answers a probe for a feature the plan lacks is not confirmed yet; 402, 403
 * and 404 are treated as "unavailable", anything else as "unknown" (@todo sandbox).
 */
final readonly class ConnectionTester
{
    public function __construct(
        private ActiveCampaignClientFactory $clientFactory,
    ) {
    }

    public function test(ConnectionCredentials $credentials): ConnectionTestResult
    {
        $client = $this->clientFactory->create($credentials);

        try {
            $user = $client->users()->me();
        } catch (ActiveCampaignApiException $e) {
            return ConnectionTestResult::failed(self::errorCode($e), $e->getMessage());
        }

        $accountName = null;
        $accountUrl = null;

        try {
            $info = $client->account()->info();
            $accountName = $info->name;
            $accountUrl = $info->accountUrl;
        } catch (ActiveCampaignApiException) {
            // only Admin users may read the account settings; fall back to the host name
        }

        $features = [];
        foreach (AccountFeature::cases() as $feature) {
            $features[$feature->value] = $this->probe($client, $feature);
        }

        return new ConnectionTestResult(
            true,
            $accountName ?? strtok($credentials->baseUrl->accountKey(), '.') ?: null,
            $accountUrl,
            $user->email,
            $features,
        );
    }

    private function probe(ActiveCampaignClient $client, AccountFeature $feature): FeatureAvailability
    {
        try {
            $client->rest()->get($feature->probePath(), new ListQuery(limit: 1));

            return FeatureAvailability::Available;
        } catch (AuthenticationException|NotFoundException|PaymentRequiredException) {
            return FeatureAvailability::Unavailable;
        } catch (ActiveCampaignApiException) {
            return FeatureAvailability::Unknown;
        }
    }

    private static function errorCode(ActiveCampaignApiException $e): string
    {
        return match (true) {
            $e instanceof AuthenticationException => 'authentication',
            $e instanceof PaymentRequiredException => 'payment_required',
            $e instanceof RateLimitedException => 'rate_limited',
            $e instanceof RetryableApiException => 'unreachable',
            default => 'error',
        };
    }
}
