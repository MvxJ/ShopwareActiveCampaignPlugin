<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

use Mvx\ActiveCampaign\Api\BaseUrl;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Ecom\Settings\EcomSettingsProvider;
use Mvx\ActiveCampaign\Log\LogCategory;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Refreshes the report snapshot of a connection with at most report.max_requests ActiveCampaign
 * requests. Skips the run (and keeps the snapshot) while the account is in a 429 cooldown or the
 * bulk lane holds more than report.max_bulk_backlog messages.
 */
#[AsMessageHandler]
final readonly class RefreshReportHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private CooldownRegistry $cooldowns,
        private EcomSettingsProvider $ecomSettings,
        private ReportRefresher $refresher,
        private ReportSnapshotStore $store,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
        #[Autowire(service: 'messenger.receiver_locator')]
        private ContainerInterface $receivers,
        #[Autowire(param: 'mvx_active_campaign.report.max_requests')]
        private int $maxRequests,
        #[Autowire(param: 'mvx_active_campaign.report.max_bulk_backlog')]
        private int $maxBulkBacklog,
    ) {
    }

    public function __invoke(RefreshReportMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            return;
        }

        $now = $this->clock->now();
        $skip = match (true) {
            $this->cooldowns->remaining(BaseUrl::fromString($connection->getApiUrl())->accountKey()) > 0 => 'cooldown',
            ($this->bulkDepth() ?? 0) > $this->maxBulkBacklog => 'bulk_backlog',
            default => null,
        };
        if ($skip !== null) {
            $this->store->setState($connection->getId(), ReportSnapshotStore::RUN, ReportStatus::Skipped, $skip, $now);

            return;
        }

        $budget = new RequestBudget($this->maxRequests);
        try {
            $this->refresher->refresh(
                $connection->getId(),
                $this->clients->forConnection($connection->getId()),
                $budget,
                $this->ecomSettings->forConnection($connection->getId())->deepDataConnectionId,
                $now,
            );
            $this->store->setState($connection->getId(), ReportSnapshotStore::RUN, ReportStatus::Ok, 'requests: ' . $budget->used(), $now);
        } catch (\Throwable $error) {
            $this->logger->error('ActiveCampaign report refresh failed: ' . $error->getMessage(), [
                'category' => LogCategory::Report->value,
                'connectionId' => $connection->getId(),
                'exception' => $error,
            ]);
            $this->store->setState($connection->getId(), ReportSnapshotStore::RUN, ReportStatus::Error, mb_substr($error->getMessage(), 0, 255), $now);
        }
    }

    private function bulkDepth(): ?int
    {
        try {
            $receiver = $this->receivers->has(QueueName::BULK) ? $this->receivers->get(QueueName::BULK) : null;

            return $receiver instanceof MessageCountAwareInterface ? $receiver->getMessageCount() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
