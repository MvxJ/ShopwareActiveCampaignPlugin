<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\Resource;

use Mvx\ActiveCampaign\Api\Exception\AuthenticationException;
use Mvx\ActiveCampaign\Api\Exception\FeatureUnavailableException;
use Mvx\ActiveCampaign\Api\Resource\CustomObject\CustomObjectClient;
use Mvx\ActiveCampaign\Sync\Engine\FailureClassifier;
use Mvx\ActiveCampaign\Sync\Engine\FailureOutcome;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A plan without custom objects (402/403 on customObjects paths) must never look like a rejected API
 * key: it is a FeatureUnavailableException, classified as a permanent feature failure (not
 * "authentication", which marks the connection as invalid). 401 stays an authentication error.
 */
#[CoversClass(CustomObjectClient::class)]
#[CoversClass(FailureClassifier::class)]
final class CustomObjectClientTest extends TestCase
{
    #[TestWith([402])]
    #[TestWith([403])]
    public function testPlanErrorsAreFeatureUnavailable(int $status): void
    {
        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json(['message' => 'Forbidden'], $status));

        try {
            $env->client()->customObjects()->upsertRecord('a1b2', 'ext', [], []);
            static::fail('Expected FeatureUnavailableException');
        } catch (FeatureUnavailableException $e) {
            static::assertFalse($e->isRetryable());
            static::assertSame($status, $e->getStatusCode());
            $failure = (new FailureClassifier())->classify($e);
            static::assertSame(FailureClassifier::FEATURE_UNAVAILABLE, $failure->code);
            static::assertNotSame('authentication', $failure->code);
            static::assertSame(FailureOutcome::GiveUp, $failure->outcome);
        }
    }

    public function testUnauthorizedStaysAnAuthenticationError(): void
    {
        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json(['message' => 'Unauthorized'], 401));

        $this->expectException(AuthenticationException::class);
        $env->client()->customObjects()->listSchemas();
    }
}
