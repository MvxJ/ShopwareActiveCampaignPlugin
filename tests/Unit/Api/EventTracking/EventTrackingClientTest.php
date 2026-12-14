<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\EventTracking;

use Mvx\ActiveCampaign\Api\EventTracking\EventTrackingClient;
use Mvx\ActiveCampaign\Api\Exception\ClientErrorException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(EventTrackingClient::class)]
final class EventTrackingClientTest extends TestCase
{
    private const KEY = 'event-key-0123456789abcdef';

    public function testSendsTheFormAndRedactsKeyAndEmail(): void
    {
        $env = new ApiTestEnvironment(true, true);
        $env->queue(new MockResponse('{"success":1,"message":"Event spawned"}'));

        $this->client($env)->track('123456', self::KEY, 'product_viewed', 'SW-1 Shirt', 'jane@example.com');

        static::assertCount(1, $env->requests);
        static::assertSame('POST', $env->requests[0]['method']);
        static::assertSame(EventTrackingClient::URL, $env->requests[0]['url']);
        $body = $env->requests[0]['options']['body'] ?? null;
        static::assertIsString($body);
        parse_str($body, $form);
        static::assertSame(['actid' => '123456', 'key' => self::KEY, 'event' => 'product_viewed', 'visit' => '{"email":"jane@example.com"}', 'eventdata' => 'SW-1 Shirt'], $form);

        $logged = json_encode(array_map(static fn ($record) => $record->context, $env->logs->getRecords()), \JSON_THROW_ON_ERROR);
        static::assertStringNotContainsString(self::KEY, $logged);
        static::assertStringNotContainsString('jane@example.com', $logged);
    }

    public function testEmptyEventDataIsOmittedAndValuesAreCut(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(new MockResponse('{"success":1}'));

        $this->client($env)->track('1', self::KEY, str_repeat('e', 40), '', 'a@b.c');

        $body = $env->requests[0]['options']['body'] ?? null;
        static::assertIsString($body);
        parse_str($body, $form);
        static::assertArrayNotHasKey('eventdata', $form);
        static::assertSame(str_repeat('e', 32), $form['event']);
    }

    public function testSuccessZeroIsPermanent(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(new MockResponse('{"success":0,"message":"Invalid key"}'));

        try {
            $this->client($env)->track('1', self::KEY, 'search', 'shirt', 'a@b.c');
            static::fail('expected an exception');
        } catch (ClientErrorException $e) {
            static::assertFalse($e->isRetryable());
            static::assertStringContainsString('Invalid key', $e->getMessage());
        }
    }

    public function testRateLimitAndServerErrorsAreRetryable(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After' => '7']]), new MockResponse('oops', ['http_code' => 503]));

        try {
            $this->client($env)->track('1', self::KEY, 'search', null, 'a@b.c');
            static::fail('expected an exception');
        } catch (RateLimitedException $e) {
            static::assertTrue($e->isRetryable());
            static::assertSame(7, $e->retryAfterSeconds());
        }

        $this->expectException(ServerErrorException::class);
        $this->client($env)->track('1', self::KEY, 'search', null, 'a@b.c');
    }

    private function client(ApiTestEnvironment $env): EventTrackingClient
    {
        return new EventTrackingClient($env->http, $env->rateLimiter, $env->logger, $env->clock);
    }
}
