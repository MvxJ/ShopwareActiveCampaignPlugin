<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Refresh;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionCollection;
use Mvx\ActiveCampaign\Rule\Data\RuleUsageFlag;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: RuleDataRefreshTask::class)]
final class RuleDataRefreshTaskHandler extends ScheduledTaskHandler
{
    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     * @param EntityRepository<ConnectionCollection>    $activecampaignConnectionRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $exceptionLogger,
        private readonly EntityRepository $activecampaignConnectionRepository,
        private readonly RuleUsageFlag $usage,
        private readonly SyncDispatcher $dispatcher,
    ) {
        parent::__construct($scheduledTaskRepository, $exceptionLogger);
    }

    public function run(): void
    {
        if (!$this->usage->anyRuleUsesAcConditions()) {
            return;
        }

        $criteria = (new Criteria())->addFilter(new EqualsFilter('active', true));
        $connections = $this->activecampaignConnectionRepository->search($criteria, Context::createCLIContext())->getEntities();
        foreach ($connections as $connection) {
            if (ConnectionResolver::isUsable($connection) && ConnectionModuleGate::allows($connection, Module::RuleBuilder)) {
                $this->dispatcher->dispatch(new RuleDataPullMessage($connection->getId()));
            }
        }
    }
}
