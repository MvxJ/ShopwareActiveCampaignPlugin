<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Retention;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Shopware\Core\Defaults;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Retention periods of the plugin configuration card "Privacy and retention", in days. Missing or
 * invalid values (0, negative) fall back to the defaults.
 */
final readonly class RetentionSettings
{
    public const DEFAULTS = [
        ConfigKey::LOG_RETENTION_DAYS => 30,
        ConfigKey::FORM_RETENTION_DAYS => 30,
        ConfigKey::WEBHOOK_RETENTION_DAYS => 30,
        ConfigKey::CART_HISTORY_DAYS => 30,
        ConfigKey::SYNC_ERROR_RETENTION_DAYS => 90,
        ConfigKey::REMOTE_CONTACT_RETENTION_DAYS => 180,
    ];

    public function __construct(
        private SystemConfigService $config,
    ) {
    }

    /**
     * @param key-of<self::DEFAULTS> $key
     */
    public function days(string $key): int
    {
        return self::valid($this->config->get($key), self::DEFAULTS[$key]);
    }

    /**
     * @param key-of<self::DEFAULTS> $key
     */
    public function cutoff(string $key, \DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify('-' . $this->days($key) . ' days');
    }

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    public static function valid(mixed $value, int $default): int
    {
        $days = filter_var($value, \FILTER_VALIDATE_INT);

        return \is_int($days) && $days > 0 ? $days : $default;
    }
}
