<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Config;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Health\HealthChecker;
use Mvx\ActiveCampaign\Privacy\Retention\RetentionSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;

#[CoversClass(ModuleConfig::class)]
#[CoversClass(Module::class)]
final class ModuleConfigTest extends TestCase
{
    private const SALES_CHANNEL_ID = '0191c1f4a0a37b4c9f1d2e3f4a5b6c7d';

    public function testModulesAreDisabledWithoutConfiguration(): void
    {
        $config = new ModuleConfig(new StaticSystemConfigService());

        static::assertFalse($config->isEnabled(Module::Contacts));
        static::assertSame([], $config->enabledModules());
        static::assertFalse($config->isDebugLogging());
        static::assertFalse($config->isPayloadLogging());
    }

    public function testGlobalValueIsUsedWithoutChannelValue(): void
    {
        $config = new ModuleConfig($this->inheritingConfig([
            Module::Contacts->configKey() => true,
            Module::DeepData->configKey() => false,
        ]));

        static::assertTrue($config->isEnabled(Module::Contacts));
        static::assertTrue($config->isEnabled(Module::Contacts, self::SALES_CHANNEL_ID));
        static::assertSame([Module::Contacts], $config->enabledModules(self::SALES_CHANNEL_ID));
    }

    public function testChannelValueOverridesGlobalValue(): void
    {
        $config = new ModuleConfig($this->inheritingConfig(
            [Module::Contacts->configKey() => true],
            [
                Module::Contacts->configKey() => false,
                Module::SiteTracking->configKey() => true,
            ],
        ));

        static::assertTrue($config->isEnabled(Module::Contacts));
        static::assertFalse($config->isEnabled(Module::Contacts, self::SALES_CHANNEL_ID));
        static::assertSame([Module::SiteTracking], $config->enabledModules(self::SALES_CHANNEL_ID));

        $states = $config->moduleStates(self::SALES_CHANNEL_ID);
        static::assertCount(\count(Module::cases()), $states);
        static::assertTrue($states['siteTracking']);
        static::assertFalse($states['contacts']);
    }

    public function testDiagnosticFlags(): void
    {
        $config = new ModuleConfig(new StaticSystemConfigService([
            ConfigKey::DEBUG_LOGGING => true,
            ConfigKey::LOG_PAYLOADS => true,
        ]));

        static::assertTrue($config->isDebugLogging());
        static::assertTrue($config->isPayloadLogging());
    }

    public function testEveryConfigKeyIsDeclaredInConfigXmlWithMatchingDefault(): void
    {
        $fields = $this->configXmlFields();

        foreach (Module::cases() as $module) {
            $name = substr($module->configKey(), \strlen(ConfigKey::PREFIX));
            static::assertArrayHasKey($name, $fields, \sprintf('Module "%s" is missing in config.xml.', $module->name));
            static::assertSame(
                $module->isEnabledByDefault() ? 'true' : 'false',
                $fields[$name],
                \sprintf('Default of module "%s" differs from config.xml.', $module->name),
            );
        }

        foreach ([ConfigKey::DEBUG_LOGGING, ConfigKey::LOG_PAYLOADS, ConfigKey::WEBHOOK_BASE_URL, ConfigKey::FORM_CONFIRM_URL, ConfigKey::FORM_RETENTION_DAYS, ConfigKey::LOG_RETENTION_DAYS, ConfigKey::REPORT_ATTRIBUTION_PREFIX, ConfigKey::HEALTH_ALERT_MINUTES, ...array_keys(RetentionSettings::DEFAULTS)] as $key) {
            static::assertArrayHasKey(substr($key, \strlen(ConfigKey::PREFIX)), $fields);
        }

        foreach (RetentionSettings::DEFAULTS as $key => $default) {
            static::assertSame((string) $default, $fields[substr($key, \strlen(ConfigKey::PREFIX))], $key);
        }

        static::assertSame((string) HealthChecker::DEFAULT_ALERT_MINUTES, $fields[substr(ConfigKey::HEALTH_ALERT_MINUTES, \strlen(ConfigKey::PREFIX))]);

        static::assertCount(\count(Module::cases()) + 12, $fields, 'config.xml declares fields without a matching key.');
    }

    /**
     * System configuration that behaves like Shopware's: a sales channel value wins,
     * otherwise the global value applies.
     *
     * @param array<string, bool> $global
     * @param array<string, bool> $channel values of self::SALES_CHANNEL_ID
     */
    private function inheritingConfig(array $global, array $channel = []): SystemConfigService
    {
        $systemConfig = $this->createStub(SystemConfigService::class);
        $systemConfig->method('getBool')->willReturnCallback(
            static function (string $key, ?string $salesChannelId = null) use ($global, $channel): bool {
                if ($salesChannelId === self::SALES_CHANNEL_ID && \array_key_exists($key, $channel)) {
                    return $channel[$key];
                }

                return $global[$key] ?? false;
            },
        );

        return $systemConfig;
    }

    /**
     * @return array<string, string> field name => default value
     */
    private function configXmlFields(): array
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../src/Resources/config/config.xml');
        static::assertNotFalse($xml);

        $fields = [];
        foreach ($xml->xpath('//input-field') ?: [] as $field) {
            $fields[(string) $field->name] = (string) $field->defaultValue;
        }

        return $fields;
    }
}
