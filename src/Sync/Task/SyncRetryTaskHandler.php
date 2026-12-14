<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Task;

use Mvx\ActiveCampaign\Form\Queue\SubmissionRequeuer;
use Mvx\ActiveCampaign\Sync\Engine\FailedSyncRetrier;
use Mvx\ActiveCampaign\Webhook\Queue\WebhookEventRequeuer;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: SyncRetryTask::class)]
final class SyncRetryTaskHandler extends ScheduledTaskHandler
{
    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $exceptionLogger,
        private readonly FailedSyncRetrier $retrier,
        private readonly WebhookEventRequeuer $webhookEvents,
        private readonly SubmissionRequeuer $formSubmissions,
    ) {
        parent::__construct($scheduledTaskRepository, $exceptionLogger);
    }

    public function run(): void
    {
        $now = new \DateTimeImmutable();
        $this->retrier->run($now);
        $this->webhookEvents->run($now);
        $this->formSubmissions->run($now);
    }
}
