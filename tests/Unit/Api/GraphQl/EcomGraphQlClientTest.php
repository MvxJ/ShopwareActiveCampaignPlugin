<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\GraphQl;

use Mvx\ActiveCampaign\Api\Exception\GraphQlException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\GraphQl\EcomGraphQlClient;
use Mvx\ActiveCampaign\Api\GraphQl\GraphQlResult;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The GraphQL error shape is assumed (HTTP 200 + errors[]), @todo sandbox.
 */
#[CoversClass(EcomGraphQlClient::class)]
#[CoversClass(GraphQlResult::class)]
final class EcomGraphQlClientTest extends TestCase
{
    public function testReturnsData(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(ApiTestEnvironment::json(['data' => ['bulkUpsertProducts' => [['id' => 'p1']]]]));

        $result = $env->client()->graphQl()->execute(
            'mutation Upsert($products: [ProductInput!]!) { bulkUpsertProducts(products: $products) { id } }',
            ['products' => [['storePrimaryId' => 'p1', 'legacyConnectionId' => 2]]],
            'Upsert',
            true,
        );

        static::assertSame([['id' => 'p1']], $result->data['bulkUpsertProducts']);
        static::assertSame('POST', $env->requests[0]['method']);
        static::assertSame(ApiTestEnvironment::URL . '/api/3/ecom/graphql', $env->requests[0]['url']);
        static::assertSame('Upsert', $env->requestBody()['operationName'] ?? null);
        static::assertSame(['products' => [['storePrimaryId' => 'p1', 'legacyConnectionId' => 2]]], $env->requestBody()['variables'] ?? null);
    }

    public function testErrorsThrow(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(ApiTestEnvironment::json(['data' => null, 'errors' => [['message' => 'Unknown field "foo" for john@example.com']]]));

        try {
            $env->client()->graphQl()->execute('{ foo }');
            static::fail('Expected GraphQlException');
        } catch (GraphQlException $e) {
            static::assertFalse($e->isRetryable());
            static::assertSame(['Unknown field "foo" for j***@e***.com'], $e->getErrorTitles());
        }
    }

    public function testThrottledAndInternalErrorCodesAreRetryable(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            ApiTestEnvironment::json(['errors' => [['message' => 'slow down', 'extensions' => ['code' => 'THROTTLED']]]]),
            ApiTestEnvironment::json(['errors' => [['message' => 'oops', 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']]]]),
        );

        try {
            $env->client()->graphQl()->execute('{ a }');
            static::fail('Expected RateLimitedException');
        } catch (RateLimitedException) {
        }

        $this->expectException(ServerErrorException::class);
        $env->client()->graphQl()->execute('{ a }');
    }

    public function testSharesTheRestRateLimitAndCooldown(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(ApiTestEnvironment::json('', 429, ['Retry-After' => '20']));

        try {
            $env->client()->graphQl()->execute('{ a }');
            static::fail('Expected RateLimitedException');
        } catch (RateLimitedException $e) {
            static::assertSame(20, $e->retryAfterSeconds());
        }

        // the 429 of the GraphQL endpoint pauses REST calls of the same account
        $this->expectException(RateLimitedException::class);
        $env->client()->contacts()->get(1);
    }

    public function testServerErrorOfAMutationIsNotRetriedUnlessIdempotent(): void
    {
        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json('', 502));

        try {
            $env->client()->graphQl()->execute('mutation { a }');
        } catch (ServerErrorException) {
        }

        static::assertCount(1, $env->requests);
    }
}
