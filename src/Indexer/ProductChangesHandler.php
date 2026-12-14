<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ProductChangesHandler
{
    public function __construct(
        private RecordChangeProcessor $processor,
    ) {
    }

    public function __invoke(ProductChangesMessage $message): void
    {
        $this->processor->process(SyncEntity::Product, $message->productIds, Lane::Live, [RemoteType::Product]);
    }
}
