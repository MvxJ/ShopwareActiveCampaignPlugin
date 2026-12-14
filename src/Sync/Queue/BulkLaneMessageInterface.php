<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

/**
 * Operation messages of other modules that belong to the bulk lane (long or low-priority work such
 * as the Rule Builder data pull), so they never delay live changes.
 */
interface BulkLaneMessageInterface extends ActiveCampaignMessageInterface
{
}
