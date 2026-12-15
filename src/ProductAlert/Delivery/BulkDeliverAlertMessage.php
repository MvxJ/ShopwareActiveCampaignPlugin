<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Mvx\ActiveCampaign\Sync\Queue\BulkLaneMessageInterface;

/**
 * DeliverAlertMessage of a large fan-out (more than AlertFanOut::BULK_THRESHOLD people): the bulk
 * lane, so a popular product never delays live changes.
 */
final readonly class BulkDeliverAlertMessage extends DeliverAlertMessage implements BulkLaneMessageInterface
{
}
