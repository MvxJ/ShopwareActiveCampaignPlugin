<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Connection;

use Mvx\ActiveCampaign\Connection\Entity\PersonalDataOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PersonalDataOptions::class)]
final class PersonalDataOptionsTest extends TestCase
{
    public function testPersonalDataOptionsDefaultToOn(): void
    {
        static::assertEquals(new PersonalDataOptions(true, true, true), PersonalDataOptions::fromArray(null));
        static::assertEquals(new PersonalDataOptions(false, true, false), PersonalDataOptions::fromArray(['names' => false, 'identifyVisitors' => 'false']));
        static::assertSame(['names' => true, 'phone' => false, 'identifyVisitors' => true], (new PersonalDataOptions(phone: false))->toArray());
    }
}
