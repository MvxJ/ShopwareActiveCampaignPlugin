<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

use Mvx\ActiveCampaign\Sync\Queue\ActiveCampaignMessageInterface;

/**
 * Sent delayed by the settle time when a product became available. It only reports when the product
 * has been available since then without a break, so stock that flips between 0 and 1 is reported once.
 */
final readonly class BackInStockSettleMessage implements ActiveCampaignMessageInterface
{
    public function __construct(
        public string $productId,
        public string $salesChannelId,
        public string $currencyId,
        public string $availableSince,
    ) {
    }
}
