<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Task;

use Mvx\ActiveCampaign\Privacy\Retention\RetentionPrunerInterface;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Daily retention cleanup: runs every RetentionPrunerInterface (event log, webhook inbox, form
 * submissions, sync errors, skipped sync rows, remote contacts). A failing pruner does not stop the
 * others.
 */
#[AsMessageHandler(handles: SyncPruneTask::class)]
final class SyncPruneTaskHandler extends ScheduledTaskHandler
{
    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     * @param iterable<RetentionPrunerInterface>        $pruners
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $exceptionLogger,
        #[AutowireIterator(RetentionPrunerInterface::TAG)]
        private readonly iterable $pruners,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct($scheduledTaskRepository, $exceptionLogger);
    }

    public function run(): void
    {
        $now = new \DateTimeImmutable();
        $counts = [];
        foreach ($this->pruners as $pruner) {
            try {
                $counts[$pruner->name()] = $pruner->prune($now);
            } catch (\Throwable $error) {
                $this->logger->error('Retention cleanup {pruner} failed: {message}', ['pruner' => $pruner->name(), 'message' => $error->getMessage(), 'exception' => $error]);
            }
        }
        $this->logger->info('Retention cleanup finished', ['counts' => $counts]);
    }
}
