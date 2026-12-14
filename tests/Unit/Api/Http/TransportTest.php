<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\Http;

use Mvx\ActiveCampaign\Api\Exception\InvalidResponseException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Exception\TransportException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Http\ApiRequest;
use Mvx\ActiveCampaign\Api\Http\HttpMethod;
use Mvx\ActiveCampaign\Api\Http\RetryPolicy;
use Mvx\ActiveCampaign\Api\Http\Transport;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(Transport::class)]
#[CoversClass(RetryPolicy::class)]
#[CoversClass(ApiLogger::class)]
final class TransportTest extends TestCase
{
    private ApiTestEnvironment $env;

    protected function setUp(): void
    {
        $this->env = new ApiTestEnvironment();
    }

    public function testSendsTokenHeaderAndComposesUrl(): void
    {
        $this->env->queue(ApiTestEnvironment::json(['contacts' => []], 200, ['RateLimit-Remaining' => '4']));

        $response = $this->transport()->send(new ApiRequest(HttpMethod::Get, 'contacts', ['filters' => ['email' => 'a@b.cd'], 'limit' => 1]));

        static::assertSame(4, $response->rateLimitRemaining);
        $request = $this->env->requests[0];
        static::assertSame('GET', $request['method']);
        static::assertSame('https://example.api-us1.com/api/3/contacts?filters[email]=a@b.cd&limit=1', $request['url']);
        static::assertContains('Api-Token: ' . ApiTestEnvironment::TOKEN, $this->headers(0));
        static::assertContains('Accept: application/json', $this->headers(0));
    }

    public function testRetriesServerErrorsWithBackoff(): void
    {
        $this->env->queue(
            ApiTestEnvironment::json('', 503),
            ApiTestEnvironment::json('<html>bad gateway</html>', 502),
            ApiTestEnvironment::json(['contact' => ['id' => '1']]),
        );

        $response = $this->transport()->send(new ApiRequest(HttpMethod::Get, 'contacts/1'));

        static::assertSame(['contact' => ['id' => '1']], $response->data);
        static::assertCount(3, $this->env->requests);
        $firstDelay = $this->env->requests[1]['time'] - $this->env->requests[0]['time'];
        $secondDelay = $this->env->requests[2]['time'] - $this->env->requests[1]['time'];
        static::assertGreaterThanOrEqual(0.4, $firstDelay);
        static::assertLessThanOrEqual(0.6, $firstDelay);
        static::assertGreaterThanOrEqual(0.8, $secondDelay);
        static::assertLessThanOrEqual(1.2, $secondDelay);
    }

    public function testThrowsServerErrorWhenRetriesAreExhausted(): void
    {
        $this->env->always(ApiTestEnvironment::json('', 500));

        $this->expectException(ServerErrorException::class);

        try {
            $this->transport()->send(new ApiRequest(HttpMethod::Get, 'contacts'));
        } finally {
            static::assertCount(3, $this->env->requests);
        }
    }

    public function testShortRetryAfterIsRetriedInline(): void
    {
        $this->env->queue(
            ApiTestEnvironment::json('', 429, ['Retry-After' => '2']),
            ApiTestEnvironment::json(['contact' => ['id' => '5']], 201),
        );

        $response = $this->transport()->send(new ApiRequest(HttpMethod::Post, 'contacts', [], ['contact' => ['email' => 'a@b.cd']]));

        static::assertSame(201, $response->statusCode);
        static::assertCount(2, $this->env->requests);
        static::assertGreaterThanOrEqual(2.0, $this->env->requests[1]['time'] - $this->env->requests[0]['time']);
    }

    public function testLongRetryAfterThrowsAndPausesTheAccount(): void
    {
        $this->env->queue(ApiTestEnvironment::json('', 429, ['Retry-After' => '30']));

        try {
            $this->transport()->send(new ApiRequest(HttpMethod::Get, 'contacts'));
            static::fail('Expected RateLimitedException');
        } catch (RateLimitedException $e) {
            static::assertSame(30, $e->retryAfterSeconds());
            static::assertSame(429, $e->getStatusCode());
            static::assertTrue($e->isRetryable());
        }

        static::assertCount(1, $this->env->requests);
        static::assertEqualsWithDelta(30.0, $this->env->cooldowns->remaining('example.api-us1.com'), 0.01);

        // every other worker of the account now waits instead of sending
        $this->expectException(RateLimitedException::class);
        $this->transport()->send(new ApiRequest(HttpMethod::Get, 'lists'));
    }

    public function testNonIdempotentPostIsNotRetriedAfterServerError(): void
    {
        $this->env->queue(ApiTestEnvironment::json('', 503));

        $this->expectException(ServerErrorException::class);

        try {
            $this->transport()->send(new ApiRequest(HttpMethod::Post, 'contacts', [], ['contact' => ['email' => 'a@b.cd']]));
        } finally {
            static::assertCount(1, $this->env->requests);
        }
    }

    public function testIdempotentPostIsRetried(): void
    {
        $this->env->queue(ApiTestEnvironment::json('', 503), ApiTestEnvironment::json(['contact' => ['id' => '1']]));

        $this->transport()->send(new ApiRequest(HttpMethod::Post, 'contact/sync', [], ['contact' => ['email' => 'a@b.cd']], true));

        static::assertCount(2, $this->env->requests);
    }

    public function testTransportErrorIsWrapped(): void
    {
        $this->env->always(new MockResponse('', ['error' => 'Could not resolve host']));

        try {
            $this->transport()->send(new ApiRequest(HttpMethod::Get, 'contacts'));
            static::fail('Expected TransportException');
        } catch (TransportException $e) {
            static::assertTrue($e->isRetryable());
            static::assertNull($e->getStatusCode());
        }

        static::assertCount(3, $this->env->requests);
    }

    public function testInvalidJsonIsRejected(): void
    {
        $this->env->queue(ApiTestEnvironment::json('<html>maintenance</html>', 200));

        $this->expectException(InvalidResponseException::class);

        $this->transport()->send(new ApiRequest(HttpMethod::Get, 'contacts'));
    }

    public function testEmptyBodyIsAnEmptyArray(): void
    {
        $this->env->queue(ApiTestEnvironment::json('', 200));

        static::assertSame([], $this->transport()->send(new ApiRequest(HttpMethod::Delete, 'contacts/1'))->data);
    }

    public function testLogsContainNoPersonalDataOrToken(): void
    {
        $env = new ApiTestEnvironment(debugLogging: true, logPayloads: true);
        $env->queue(
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('contact')),
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('error_422'), 422),
        );
        $transport = $env->factory()->transport($env->credentials());
        $body = ['contact' => ['email' => 'john.doe@example.com', 'phone' => '+48 600 123 456', 'firstName' => 'John', 'note' => ApiTestEnvironment::TOKEN]];

        $transport->send(new ApiRequest(HttpMethod::Post, 'contact/sync', [], $body, true));

        try {
            $transport->send(new ApiRequest(HttpMethod::Post, 'contacts', [], $body));
            static::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            static::assertStringNotContainsString('john.doe@example.com', $e->getMessage());
        }

        $logs = $env->allLogs();
        static::assertCount(2, $env->logs->getRecords());
        static::assertTrue($env->logs->hasInfoThatContains('ActiveCampaign API request'));
        static::assertTrue($env->logs->hasWarningThatContains('ActiveCampaign API request failed'));
        static::assertStringContainsString('j***@e***.com', $logs);
        foreach (['john.doe', '600 123 456', '600123456', 'John', ApiTestEnvironment::TOKEN] as $secret) {
            static::assertStringNotContainsString($secret, $logs);
        }
    }

    public function testPayloadsAreOnlyLoggedWithBothFlags(): void
    {
        foreach ([[false, false], [true, false], [false, true]] as [$debug, $payloads]) {
            $env = new ApiTestEnvironment($debug, $payloads);
            $env->queue(ApiTestEnvironment::json(['ok' => true]));
            $env->factory()->transport($env->credentials())->send(new ApiRequest(HttpMethod::Post, 'tags', [], ['tag' => ['tag' => 'x']]));

            $context = $env->logs->getRecords()[0]->context;
            static::assertArrayNotHasKey('request', $context);
            static::assertArrayNotHasKey('response', $context);
            static::assertSame('/tags', $context['path']);
            static::assertSame(200, $context['status']);
        }

        $env = new ApiTestEnvironment(true, true);
        $env->queue(ApiTestEnvironment::json(['ok' => true]));
        $env->factory()->transport($env->credentials())->send(new ApiRequest(HttpMethod::Post, 'tags', [], ['tag' => ['tag' => 'x']]));
        static::assertSame(['tag' => ['tag' => 'x']], $env->logs->getRecords()[0]->context['request']);
    }

    private function transport(): Transport
    {
        return $this->env->factory()->transport($this->env->credentials());
    }

    /**
     * @return list<string>
     */
    private function headers(int $index): array
    {
        $headers = $this->env->requests[$index]['options']['headers'] ?? [];
        \assert(\is_array($headers));

        return array_values(array_filter($headers, 'is_string'));
    }
}
