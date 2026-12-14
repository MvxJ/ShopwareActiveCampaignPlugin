<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Task;

use Mvx\ActiveCampaign\Form\Submission\SubmissionPruner;
use Mvx\ActiveCampaign\Log\LogPruner;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: SyncPruneTask::class)]
final class SyncPruneTaskHandler extends ScheduledTaskHandler
{
    public const KEEP_SKIPPED_DAYS = 30;

    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $exceptionLogger,
        private readonly SyncStateStore $store,
        private readonly WebhookEventStore $webhookEvents,
        private readonly SubmissionPruner $formSubmissions,
        private readonly LogPruner $logs,
    ) {
        parent::__construct($scheduledTaskRepository, $exceptionLogger);
    }

    public function run(): void
    {
        $this->store->pruneSkipped(new \DateTimeImmutable('-' . self::KEEP_SKIPPED_DAYS . ' days'));
        $this->webhookEvents->prune(new \DateTimeImmutable());
        $this->formSubmissions->run(new \DateTimeImmutable());
        $this->logs->run(new \DateTimeImmutable());
    }
}
