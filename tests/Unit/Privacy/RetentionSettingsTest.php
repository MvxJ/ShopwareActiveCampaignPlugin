<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Privacy;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Privacy\Retention\RetentionSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;

#[CoversClass(RetentionSettings::class)]
final class RetentionSettingsTest extends TestCase
{
    public function testConfiguredDaysOrDefaults(): void
    {
        $settings = new RetentionSettings(new StaticSystemConfigService([
            ConfigKey::LOG_RETENTION_DAYS => 7,
            ConfigKey::WEBHOOK_RETENTION_DAYS => 0,
            ConfigKey::CART_HISTORY_DAYS => '-3',
            ConfigKey::SYNC_ERROR_RETENTION_DAYS => '14',
        ]));

        static::assertSame(7, $settings->days(ConfigKey::LOG_RETENTION_DAYS));
        static::assertSame(30, $settings->days(ConfigKey::WEBHOOK_RETENTION_DAYS), '0 is not allowed');
        static::assertSame(30, $settings->days(ConfigKey::CART_HISTORY_DAYS));
        static::assertSame(14, $settings->days(ConfigKey::SYNC_ERROR_RETENTION_DAYS));
        static::assertSame(180, $settings->days(ConfigKey::REMOTE_CONTACT_RETENTION_DAYS));
        static::assertSame('2026-01-25', $settings->cutoff(ConfigKey::LOG_RETENTION_DAYS, new \DateTimeImmutable('2026-02-01'))->format('Y-m-d'));
    }
}
