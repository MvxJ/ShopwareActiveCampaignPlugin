<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Sync\Engine;

use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Sync\Engine\FailureClassifier;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Mvx\ActiveCampaign\Sync\Engine\SyncProcessorRegistry;
use Mvx\ActiveCampaign\Sync\Engine\SyncRetryPolicy;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Tests\Unit\Sync\Queue\RecordingBus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Stamp\DelayStamp;

#[CoversClass(OperationRetrier::class)]
final class OperationRetrierTest extends TestCase
{
    private RecordingBus $bus;

    private OperationRetrier $retrier;

    protected function setUp(): void
    {
        $this->bus = new RecordingBus();
        $this->retrier = new OperationRetrier(
            new FailureClassifier(),
            new SyncRetryPolicy([60, 300]),
            new SyncDispatcher($this->bus, new SyncProcessorRegistry([], []), 5),
            new NullLogger(),
        );
    }

    public function testSuccess(): void
    {
        static::assertTrue($this->retrier->run(new RefreshMetadataMessage('c1'), static function (): void {
        }));
        static::assertSame([], $this->bus->envelopes);
    }

    public function testTemporaryErrorRequeuesWithTheNextAttemptUntilTheLast(): void
    {
        $fail = static fn () => throw new ServerErrorException('down', 503);

        static::assertFalse($this->retrier->run(new RefreshMetadataMessage('c1'), $fail));
        static::assertFalse($this->retrier->run(new RefreshMetadataMessage('c1', 1), $fail));
        static::assertFalse($this->retrier->run(new RefreshMetadataMessage('c1', 2), $fail));

        static::assertCount(2, $this->bus->envelopes, 'the third failure gives up');
        $first = $this->bus->envelopes[0];
        static::assertEquals(new RefreshMetadataMessage('c1', 1), $first->getMessage());
        static::assertGreaterThanOrEqual(54000, $first->last(DelayStamp::class)?->getDelay());
        static::assertEquals(new RefreshMetadataMessage('c1', 2), $this->bus->envelopes[1]->getMessage());
    }

    public function testRateLimitKeepsTheAttempt(): void
    {
        $this->retrier->run(new RefreshMetadataMessage('c1', 1), static fn () => throw new RateLimitedException('slow', 20, 429));

        static::assertEquals(new RefreshMetadataMessage('c1', 1), $this->bus->envelopes[0]->getMessage());
        static::assertGreaterThanOrEqual(20000, $this->bus->envelopes[0]->last(DelayStamp::class)?->getDelay());
    }

    public function testPermanentErrorIsDropped(): void
    {
        $this->retrier->run(new RefreshMetadataMessage('c1'), static fn () => throw new ValidationException('invalid', 422));

        static::assertSame([], $this->bus->envelopes);
    }
}
