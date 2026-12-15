<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Further checks of the health report (e.g. the coupon code pools). Database only, no ActiveCampaign
 * call. Auto-tagged.
 */
#[AutoconfigureTag(self::TAG)]
interface HealthCheckContributorInterface
{
    public const TAG = 'mvx_active_campaign.health.contributor';

    /**
     * @param list<string>|null $connectionIds only these connections (null: every active connection)
     *
     * @return list<HealthCheck>
     */
    public function checks(?array $connectionIds): array;
}
