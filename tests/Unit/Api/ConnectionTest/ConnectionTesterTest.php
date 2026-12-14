<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\ConnectionTest;

use Mvx\ActiveCampaign\Api\ConnectionTest\AccountFeature;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTester;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTestResult;
use Mvx\ActiveCampaign\Api\ConnectionTest\FeatureAvailability;
use Mvx\ActiveCampaign\Api\Http\RetryPolicy;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Probe semantics for plans without a feature are assumed (402/403/404 = unavailable), @todo sandbox.
 */
#[CoversClass(ConnectionTester::class)]
#[CoversClass(ConnectionTestResult::class)]
#[CoversClass(AccountFeature::class)]
final class ConnectionTesterTest extends TestCase
{
    public function testAllFeaturesAvailable(): void
    {
        $result = $this->test(
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('users_me')),
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('settings_account')),
            ApiTestEnvironment::json(['connections' => [], 'meta' => ['total' => '0']]),
            ApiTestEnvironment::json(['schemas' => [], 'meta' => ['total' => 0]]),
            ApiTestEnvironment::json(['dealGroups' => [], 'meta' => ['total' => 0]]),
        );

        static::assertTrue($result->successful);
        static::assertSame('Example Shop GmbH', $result->accountName);
        static::assertSame('example.activehosted.com', $result->accountUrl);
        static::assertSame('anna.admin@example.com', $result->userEmail);
        static::assertSame(FeatureAvailability::Available, $result->feature(AccountFeature::DeepData));
        static::assertSame(FeatureAvailability::Available, $result->feature(AccountFeature::CustomObjects));
        static::assertSame(FeatureAvailability::Available, $result->feature(AccountFeature::Crm));
        static::assertSame(['deepData' => 'available', 'customObjects' => 'available', 'crm' => 'available'], $result->toArray()['features']);
    }

    public function testAccountSettingsForbiddenFallsBackToHost(): void
    {
        $result = $this->test(
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('users_me')),
            ApiTestEnvironment::json(['message' => 'You are not authorized to access this resource'], 403),
            ApiTestEnvironment::json(['connections' => []]),
            ApiTestEnvironment::json(['schemas' => []]),
            ApiTestEnvironment::json(['dealGroups' => []]),
        );

        static::assertTrue($result->successful);
        static::assertSame('example', $result->accountName);
        static::assertNull($result->accountUrl);
    }

    public function testMissingFeaturesAreUnavailable(): void
    {
        $result = $this->test(
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('users_me')),
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('settings_account')),
            ApiTestEnvironment::json(['message' => 'You are not authorized to access this resource'], 403),
            ApiTestEnvironment::json('', 404),
            ApiTestEnvironment::json(['message' => 'Forbidden'], 403),
        );

        static::assertSame(FeatureAvailability::Unavailable, $result->feature(AccountFeature::DeepData));
        static::assertSame(FeatureAvailability::Unavailable, $result->feature(AccountFeature::CustomObjects));
        static::assertSame(FeatureAvailability::Unavailable, $result->feature(AccountFeature::Crm));
    }

    public function testFailingProbeIsUnknown(): void
    {
        $result = $this->test(
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('users_me')),
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('settings_account')),
            ApiTestEnvironment::json('', 500),
            ApiTestEnvironment::json('', 429, ['Retry-After' => '30']),
        );

        static::assertTrue($result->successful);
        static::assertSame(FeatureAvailability::Unknown, $result->feature(AccountFeature::DeepData));
        static::assertSame(FeatureAvailability::Unknown, $result->feature(AccountFeature::CustomObjects));
    }

    public function testInvalidTokenFails(): void
    {
        $result = $this->test(ApiTestEnvironment::json(['message' => 'No Result found for User with id 0'], 401));

        static::assertFalse($result->successful);
        static::assertSame('authentication', $result->errorCode);
        static::assertSame([], $result->features);
    }

    public function testUnreachableAccountFails(): void
    {
        $result = $this->test(new MockResponse('', ['error' => 'Could not resolve host']));

        static::assertFalse($result->successful);
        static::assertSame('unreachable', $result->errorCode);
    }

    private function test(MockResponse ...$responses): ConnectionTestResult
    {
        $env = new ApiTestEnvironment();
        $env->queue(...$responses);

        // one attempt per request keeps the response queue in step with the calls
        $tester = new ConnectionTester($env->factory(new RetryPolicy(maxAttempts: 1)));

        return $tester->test($env->credentials());
    }
}
