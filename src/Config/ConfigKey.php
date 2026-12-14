<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Config;

final class ConfigKey
{
    public const PREFIX = 'MvxActiveCampaign.config.';

    public const DEBUG_LOGGING = self::PREFIX . 'debugLogging';

    public const LOG_PAYLOADS = self::PREFIX . 'logPayloads';

    public const WEBHOOK_BASE_URL = self::PREFIX . 'webhookBaseUrl';

    public const FORM_CONFIRM_URL = self::PREFIX . 'formConfirmUrl';

    public const FORM_RETENTION_DAYS = self::PREFIX . 'formRetentionDays';

    public const LOG_RETENTION_DAYS = self::PREFIX . 'logRetentionDays';

    public const REPORT_ATTRIBUTION_PREFIX = self::PREFIX . 'reportAttributionPrefix';

    private function __construct()
    {
    }
}
