<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

use Mvx\ActiveCampaign\Sync\Queue\ActiveCampaignMessageInterface;

/**
 * Compares availability and price of products somebody waits for with their stored state.
 */
final readonly class ProductAlertCheckMessage implements ActiveCampaignMessageInterface
{
    /**
     * @param list<string> $productIds
     */
    public function __construct(
        public array $productIds,
    ) {
    }
}
