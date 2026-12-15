<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertStatus;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertModule;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettingsProvider;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Tracking\Event\EventTracker;
use Mvx\ActiveCampaign\Tracking\Event\TrackEventMessage;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Delivers one alert: the contact is synced with the SW_ALERT_* fields (one request, it is created
 * when missing), then the event back_in_stock or price_drop is queued for event tracking, which only
 * records events of existing contacts. A retry repeats the sync (idempotent); the event is queued
 * once, at the end. A second alert of the same contact within the gap waits, so the fields of the
 * first one stay until ActiveCampaign has sent its e-mail.
 *
 * @todo sandbox: check that ActiveCampaign starts the automation for a contact that is only on the
 *       notification list and that the e-mail shows the fields written right before the event.
 */
#[AsMessageHandler]
final readonly class DeliverAlertHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private ProductAlertModule $module,
        private AlertSettingsProvider $settings,
        private ProductAlertStore $alerts,
        private AlertContentBuilder $content,
        private AlertFieldProvider $fields,
        private ContactGap $gap,
        private OperationRetrier $retrier,
        private SyncDispatcher $dispatcher,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DeliverAlertMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !$this->module->isOn($connection, $message->salesChannelId) || !EventTracker::isConfigured($connection)) {
            $this->logger->info('Product alert dropped: the module or event tracking is off', ['connectionId' => $message->connectionId, 'type' => $message->type]);

            return;
        }
        if ($message->alertId !== null && $this->alerts->find($message->alertId)?->status !== AlertStatus::Notified) {
            // cancelled or erased meanwhile
            return;
        }

        $settings = $this->settings->forConnection($connection->getId());
        $now = $this->clock->now();
        $wait = $this->gap->waitSeconds($connection->getId(), $message->email, $settings->contactGapMinutes, $now);
        if ($wait > 0) {
            $this->dispatcher->dispatch($message, $wait * 1000);

            return;
        }

        $this->retrier->run($message, function () use ($message, $settings): void {
            $client = $this->clients->forConnection($message->connectionId);
            $content = $this->content->build($message);
            $fieldValues = [];
            foreach ($this->fields->ensure($message->connectionId) as $perstag => $fieldId) {
                $fieldValues[$fieldId] = $content->fields()[$perstag] ?? '';
            }
            $client->contacts()->sync(new ContactPayload($message->email, fieldValues: $fieldValues));

            $now = $this->clock->now();
            $this->dispatcher->dispatch(new TrackEventMessage(
                $message->connectionId,
                $message->type,
                $message->email,
                $content->productNumber !== '' ? $content->productNumber : null,
                $now->getTimestamp(),
            ));
            $this->gap->record($message->connectionId, $message->email, $settings->contactGapMinutes, $now);
        });
    }
}
