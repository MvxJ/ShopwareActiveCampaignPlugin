<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Config;

final class ConfigKey
{
    public const PREFIX = 'MvxActiveCampaign.config.';

    public const DEBUG_LOGGING = self::PREFIX . 'debugLogging';

    public const LOG_PAYLOADS = self::PREFIX . 'logPayloads';

    /** Minutes a connection may fail before the administration is alerted (0 = never). */
    public const HEALTH_ALERT_MINUTES = self::PREFIX . 'healthAlertMinutes';

    public const WEBHOOK_BASE_URL = self::PREFIX . 'webhookBaseUrl';

    public const FORM_CONFIRM_URL = self::PREFIX . 'formConfirmUrl';

    public const FORM_RETENTION_DAYS = self::PREFIX . 'formRetentionDays';

    public const LOG_RETENTION_DAYS = self::PREFIX . 'logRetentionDays';

    public const WEBHOOK_RETENTION_DAYS = self::PREFIX . 'webhookRetentionDays';

    public const CART_HISTORY_DAYS = self::PREFIX . 'cartHistoryDays';

    public const SYNC_ERROR_RETENTION_DAYS = self::PREFIX . 'syncErrorRetentionDays';

    public const REMOTE_CONTACT_RETENTION_DAYS = self::PREFIX . 'remoteContactRetentionDays';

    public const REPORT_ATTRIBUTION_PREFIX = self::PREFIX . 'reportAttributionPrefix';

    private function __construct()
    {
    }
}
