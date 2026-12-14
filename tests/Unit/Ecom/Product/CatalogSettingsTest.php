<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Ecom\Product;

use Mvx\ActiveCampaign\Ecom\Product\CatalogSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CatalogSettings::class)]
final class CatalogSettingsTest extends TestCase
{
    public function testConfiguredChannelWinsWhenTheProductIsVisibleThere(): void
    {
        $settings = new CatalogSettings(1, ['first', 'second', 'third'], 'third');

        static::assertSame('third', $settings->channelFor(['second', 'third']));
        static::assertSame('second', $settings->channelFor(['second']), 'fallback: first assigned channel it is visible in');
        static::assertSame('first', $settings->channelFor(['first']));
        static::assertNull($settings->channelFor(['other']));
        static::assertSame('third', $settings->defaultChannel());
    }

    public function testWithoutConfiguredChannelTheAssignmentOrderDecides(): void
    {
        $settings = new CatalogSettings(1, ['first', 'second']);

        static::assertSame('first', $settings->channelFor(['second', 'first']));
        static::assertSame('second', $settings->channelFor(['second']));
        static::assertSame('first', $settings->defaultChannel());
        static::assertNull((new CatalogSettings(1, [], 'gone'))->defaultChannel(), 'a configured channel must still be assigned');
    }

    public function testCategoryFilterMatchesTheCategoryTree(): void
    {
        static::assertTrue((new CatalogSettings())->matchesCategories([]), 'no filter: all products');

        $settings = new CatalogSettings(1, [], null, ['shoes']);
        static::assertTrue($settings->matchesCategories(['root', 'shoes', 'running']), 'subcategory of the filter');
        static::assertFalse($settings->matchesCategories(['root', 'shirts']));
        static::assertFalse($settings->matchesCategories([]));
    }
}
