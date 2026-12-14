<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Config;

final class ConfigKey
{
    public const PREFIX = 'MvxActiveCampaign.config.';

    public const DEBUG_LOGGING = self::PREFIX . 'debugLogging';

    public const LOG_PAYLOADS = self::PREFIX . 'logPayloads';

    public const WEBHOOK_BASE_URL = self::PREFIX . 'webhookBaseUrl';

    private function __construct()
    {
    }
}
