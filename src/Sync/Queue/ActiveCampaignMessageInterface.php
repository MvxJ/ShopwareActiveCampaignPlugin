<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

/**
 * Marker of every queue message of the plugin. shopware.messenger.routing_overwrite sends it to the
 * activecampaign transport. It extends AsyncMessageInterface, so even without the overwrite a message
 * goes to the async transport and is never handled inside the request.
 */
interface ActiveCampaignMessageInterface extends AsyncMessageInterface
{
}
