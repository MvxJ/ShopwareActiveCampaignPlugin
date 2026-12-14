<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Log;

use Monolog\Level;
use Monolog\LogRecord;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Log\RedactingProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RedactingProcessor::class)]
final class RedactingProcessorTest extends TestCase
{
    public function testMasksMessageAndContextButKeepsTheException(): void
    {
        $exception = new \RuntimeException('raw anna@example.com');
        $record = new LogRecord(new \DateTimeImmutable(), 'activecampaign', Level::Error, 'Sync of anna@example.com failed, call +48 600 123 456', [
            'email' => 'anna@example.com',
            'firstName' => 'Anna',
            'payload' => ['contact' => ['phone' => '600123456', 'lastName' => 'Nowak']],
            'apiToken' => 'secret',
            'connectionId' => '0190000000007000800000000000000a',
            'exception' => $exception,
        ]);

        $result = (new RedactingProcessor(new Redactor()))($record);

        static::assertSame('Sync of a***@e***.com failed, call *********56', $result->message);
        static::assertSame('a***@e***.com', $result->context['email']);
        static::assertSame('***', $result->context['firstName']);
        static::assertSame(['contact' => ['phone' => '*******56', 'lastName' => '***']], $result->context['payload']);
        static::assertSame('***', $result->context['apiToken']);
        static::assertSame('0190000000007000800000000000000a', $result->context['connectionId']);
        static::assertSame($exception, $result->context['exception']);
    }
}
