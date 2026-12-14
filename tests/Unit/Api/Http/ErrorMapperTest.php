<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\Http;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Exception\AuthenticationException;
use Mvx\ActiveCampaign\Api\Exception\ClientErrorException;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\PayloadTooLargeException;
use Mvx\ActiveCampaign\Api\Exception\PaymentRequiredException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Http\ErrorMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ErrorMapper::class)]
final class ErrorMapperTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string, class-string<ActiveCampaignApiException>, bool, list<string>}>
     */
    public static function responses(): iterable
    {
        $errors = '{"errors":[{"title":"The contact email was not provided."}]}';

        yield '400 errors[]' => [400, $errors, ClientErrorException::class, false, ['The contact email was not provided.']];
        yield '401 message' => [401, '{"message":"No Result found for Subscriber with id 0"}', AuthenticationException::class, false, ['No Result found for Subscriber with id 0']];
        yield '402 empty' => [402, '', PaymentRequiredException::class, false, []];
        yield '403 message' => [403, '{"message":"You are not authorized to access this resource"}', AuthenticationException::class, false, ['You are not authorized to access this resource']];
        yield '404 empty' => [404, '', NotFoundException::class, false, []];
        yield '413 html' => [413, '<html>Request Entity Too Large</html>', PayloadTooLargeException::class, false, []];
        yield '422 pointer' => [422, '{"errors":[{"title":"Invalid","source":{"pointer":"/data/attributes/email"}}]}', ValidationException::class, false, ['Invalid (/data/attributes/email)']];
        yield '429 empty' => [429, '', RateLimitedException::class, true, []];
        yield '500 html' => [500, '<html>Internal Server Error</html>', ServerErrorException::class, true, []];
        yield '502 empty' => [502, '', ServerErrorException::class, true, []];
        yield '503 json' => [503, '{"message":"Service Unavailable"}', ServerErrorException::class, true, ['Service Unavailable']];
        yield '408' => [408, '', ServerErrorException::class, true, []];
        yield '409' => [409, $errors, ClientErrorException::class, false, ['The contact email was not provided.']];
    }

    /**
     * @param class-string<ActiveCampaignApiException> $expectedClass
     * @param list<string> $titles
     */
    #[DataProvider('responses')]
    public function testMapsStatusToException(int $status, string $body, string $expectedClass, bool $retryable, array $titles): void
    {
        $exception = (new ErrorMapper())->map($status, $body, null, 'POST', '/contacts', new \DateTimeImmutable());

        static::assertInstanceOf($expectedClass, $exception);
        static::assertSame($retryable, $exception->isRetryable());
        static::assertSame($status, $exception->getStatusCode());
        static::assertSame('/contacts', $exception->getPath());
        static::assertSame($titles, $exception->getErrorTitles());
    }

    public function testRateLimitCarriesRetryAfter(): void
    {
        $exception = (new ErrorMapper())->map(429, '', '7', 'GET', '/contacts', new \DateTimeImmutable());

        static::assertInstanceOf(RateLimitedException::class, $exception);
        static::assertSame(7, $exception->retryAfterSeconds());
    }

    public function testTitlesAreRedacted(): void
    {
        $exception = (new ErrorMapper())->map(
            422,
            '{"errors":[{"title":"Email john.doe@example.com is invalid, token secret-123"}]}',
            null,
            'POST',
            '/contacts',
            new \DateTimeImmutable(),
            ['secret-123'],
        );

        static::assertSame(['Email j***@e***.com is invalid, token ***'], $exception->getErrorTitles());
        static::assertStringNotContainsString('john.doe', $exception->getMessage());
    }
}
