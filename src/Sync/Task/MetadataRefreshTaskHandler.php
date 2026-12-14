<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Task;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionCollection;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataHandler;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: MetadataRefreshTask::class)]
final class MetadataRefreshTaskHandler extends ScheduledTaskHandler
{
    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     * @param EntityRepository<ConnectionCollection>    $activecampaignConnectionRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $exceptionLogger,
        private readonly EntityRepository $activecampaignConnectionRepository,
        private readonly RefreshMetadataHandler $refreshHandler,
        private readonly SyncDispatcher $dispatcher,
    ) {
        parent::__construct($scheduledTaskRepository, $exceptionLogger);
    }

    public function run(): void
    {
        if (!$this->refreshHandler->hasRefreshers()) {
            return;
        }

        $criteria = (new Criteria())->addFilter(new EqualsFilter('active', true));
        $ids = $this->activecampaignConnectionRepository->searchIds($criteria, Context::createCLIContext())->getIds();
        foreach ($ids as $id) {
            if (\is_string($id)) {
                $this->dispatcher->dispatch(new RefreshMetadataMessage($id));
            }
        }
    }
}
