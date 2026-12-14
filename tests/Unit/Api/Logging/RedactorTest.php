<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\Logging;

use Mvx\ActiveCampaign\Api\Logging\Redactor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Redactor::class)]
final class RedactorTest extends TestCase
{
    public function testMasksEmailsAndPhonesInStrings(): void
    {
        $redactor = new Redactor();

        static::assertSame(
            'Contact j***@e***.com (phone *********56) exists',
            $redactor->redactString('Contact john.doe@example.com (phone +48 600 123 456) exists'),
        );
        static::assertSame('Order 1234 total 99.95', $redactor->redactString('Order 1234 total 99.95'));
    }

    public function testMasksKeysAtAnyDepthAndSecrets(): void
    {
        $redacted = (new Redactor())->redact([
            'contact' => [
                'email' => 'john.doe@example.com',
                'firstName' => 'John',
                'last_name' => 'Doe',
                'phone' => '600123456',
                'address_1' => 'Main street 1',
                'fieldValues' => [['field' => '1', 'value' => 'mail me at jane@example.org']],
                'id' => 42,
                'active' => true,
            ],
            'apiToken' => 'abc',
            'note' => 'token is secret-xyz',
        ], ['secret-xyz']);

        static::assertSame([
            'contact' => [
                'email' => 'j***@e***.com',
                'firstName' => '***',
                'last_name' => '***',
                'phone' => '*******56',
                'address_1' => '***',
                'fieldValues' => [['field' => '1', 'value' => 'mail me at j***@e***.org']],
                'id' => 42,
                'active' => true,
            ],
            'apiToken' => '***',
            'note' => 'token is ***',
        ], $redacted);
    }
}
