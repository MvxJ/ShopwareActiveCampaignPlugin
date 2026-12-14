<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Removal;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Removes data that a connection created in ActiveCampaign before the connection is deleted.
 * Implementations are collected automatically; webhooks registered for a connection must use URLs
 * containing /mvx-active-campaign/webhook/<connection id> so that their cleanup can find them.
 */
#[AutoconfigureTag(self::TAG)]
interface ConnectionRemoteCleanupInterface
{
    public const TAG = 'mvx_active_campaign.connection_remote_cleanup';

    /**
     * Short machine name of the step shown in the removal report, e.g. "deepDataConnection".
     */
    public function name(): string;

    /**
     * @throws ActiveCampaignApiException
     *
     * @return bool true when something was removed, false when there was nothing to remove
     */
    public function cleanUp(ConnectionEntity $connection, ActiveCampaignClient $client): bool;
}
