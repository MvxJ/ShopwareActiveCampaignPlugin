<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Resync;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Write\ConnectionRecoveredEvent;
use Shopware\Core\Framework\DataAbstractionLayer\EntityWriteResult;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Starts a resync run automatically when records may be missing in ActiveCampaign: a connection is
 * switched on, a module is switched on in a connection, a sales channel is assigned or the
 * credentials work again. Cheap, because records whose payload did not change send nothing; a run
 * is not started while another one of the same scope is queued or running. Mapping, tag rule and
 * catalog changes are not handled here: they resend many contacts, so the administration asks first.
 */
final readonly class AutoResyncSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private ConnectionResyncer $resyncer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'activecampaign_connection.written' => 'onConnectionWritten',
            'activecampaign_connection_sales_channel.written' => 'onAssignmentWritten',
            ConnectionRecoveredEvent::class => 'onRecovered',
        ];
    }

    public function onConnectionWritten(EntityWrittenEvent $event): void
    {
        foreach ($event->getWriteResults() as $result) {
            $id = $result->getPrimaryKey();
            if (!\is_string($id) || $result->getOperation() === EntityWriteResult::OPERATION_DELETE) {
                continue;
            }
            $payload = $result->getPayload();

            if (($payload['active'] ?? null) === true && $result->getOperation() === EntityWriteResult::OPERATION_UPDATE) {
                $this->resyncer->start($id, null, [], false, ResyncTrigger::Auto);

                continue;
            }

            $toggles = $payload['moduleToggles'] ?? null;
            if (\is_array($toggles)) {
                $modules = [];
                foreach ($toggles as $module => $enabled) {
                    if ($enabled === true && ($case = Module::tryFrom((string) $module)) !== null) {
                        $modules[] = $case;
                    }
                }
                $types = $this->resyncer->typesForModules($modules);
                if ($types !== []) {
                    $this->resyncer->start($id, null, $types, false, ResyncTrigger::Auto);
                }
            }
        }
    }

    public function onAssignmentWritten(EntityWrittenEvent $event): void
    {
        foreach ($event->getWriteResults() as $result) {
            if ($result->getOperation() !== EntityWriteResult::OPERATION_INSERT) {
                continue;
            }
            $payload = $result->getPayload();
            if (\is_string($payload['connectionId'] ?? null) && \is_string($payload['salesChannelId'] ?? null)) {
                $this->resyncer->start($payload['connectionId'], $payload['salesChannelId'], [], false, ResyncTrigger::Auto);
            }
        }
    }

    public function onRecovered(ConnectionRecoveredEvent $event): void
    {
        $this->resyncer->start($event->connectionId, null, [], false, ResyncTrigger::Auto);
    }
}
