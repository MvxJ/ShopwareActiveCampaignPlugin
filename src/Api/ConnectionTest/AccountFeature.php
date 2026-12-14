<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\ConnectionTest;

/**
 * Plan features the connection test probes for.
 */
enum AccountFeature: string
{
    case DeepData = 'deepData';
    case CustomObjects = 'customObjects';
    case Crm = 'crm';

    /**
     * Cheap read request that only succeeds when the feature is available.
     */
    public function probePath(): string
    {
        return match ($this) {
            self::DeepData => 'connections',
            self::CustomObjects => 'customObjects/schemas',
            // @todo sandbox the answer of plans without the CRM (deals)
            self::Crm => 'dealGroups',
        };
    }
}
