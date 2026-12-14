<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Sync\Engine;

use Mvx\ActiveCampaign\Api\Exception\AuthenticationException;
use Mvx\ActiveCampaign\Api\Exception\ClientErrorException;
use Mvx\ActiveCampaign\Api\Exception\InvalidResponseException;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\PayloadTooLargeException;
use Mvx\ActiveCampaign\Api\Exception\PaymentRequiredException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Exception\TransportException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Sync\Engine\FailureClassifier;
use Mvx\ActiveCampaign\Sync\Engine\FailureOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FailureClassifier::class)]
final class FailureClassifierTest extends TestCase
{
    /**
     * @return iterable<string, array{\Throwable, FailureOutcome, string}>
     */
    public static function errors(): iterable
    {
        yield '429' => [new RateLimitedException('slow down', 30, 429), FailureOutcome::RateLimited, 'rate_limited'];
        yield '503' => [new ServerErrorException('down', 503), FailureOutcome::Retry, 'http_503'];
        yield 'network' => [new TransportException('timeout'), FailureOutcome::Retry, 'transport'];
        yield '401' => [new AuthenticationException('bad token', 401), FailureOutcome::AccountBlocked, 'authentication'];
        yield '402' => [new PaymentRequiredException('plan', 402), FailureOutcome::AccountBlocked, 'payment_required'];
        yield '422' => [new ValidationException('invalid', 422), FailureOutcome::GiveUp, 'http_422'];
        yield '404' => [new NotFoundException('gone', 404), FailureOutcome::GiveUp, 'http_404'];
        yield '413' => [new PayloadTooLargeException('big', 413), FailureOutcome::GiveUp, 'http_413'];
        yield '400' => [new ClientErrorException('bad', 400), FailureOutcome::GiveUp, 'http_400'];
        yield 'invalid response' => [new InvalidResponseException('not json'), FailureOutcome::GiveUp, 'invalid_response'];
        yield 'credentials' => [new ConnectionUnavailableException('no key'), FailureOutcome::Retry, 'connection_unavailable'];
        yield 'bug' => [new \TypeError('bug'), FailureOutcome::Internal, 'internal_error'];
    }

    #[DataProvider('errors')]
    public function testClassification(\Throwable $error, FailureOutcome $outcome, string $code): void
    {
        $failure = (new FailureClassifier())->classify($error);

        static::assertSame($outcome, $failure->outcome);
        static::assertSame($code, $failure->code);
        static::assertSame($error, $failure->exception);
    }

    public function testRateLimitCarriesRetryAfter(): void
    {
        static::assertSame(30, (new FailureClassifier())->classify(new RateLimitedException('slow down', 30, 429))->retryAfterSeconds);
        static::assertTrue(FailureOutcome::RateLimited->stopsBatch());
        static::assertTrue(FailureOutcome::AccountBlocked->stopsBatch());
        static::assertFalse(FailureOutcome::Retry->stopsBatch());
    }
}
