<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Mvx\ActiveCampaign\Sync\Queue\ActiveCampaignMessageInterface;

/**
 * Products whose catalog payload may have changed outside a DAL write (stock of orders, removed
 * visibilities). Handled by ProductChangesHandler through RecordChangeProcessor on the live lane,
 * so the request that caused the change builds no payloads. Ids are hex.
 */
final readonly class ProductChangesMessage implements ActiveCampaignMessageInterface
{
    /**
     * @param list<string> $productIds
     */
    public function __construct(
        public array $productIds,
    ) {
    }
}
