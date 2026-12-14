<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Dispatch;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Flow\Config\FlowActionConfig;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Tracking\Event\EventTracker;
use Mvx\ActiveCampaign\Tracking\Event\TrackEventMessage;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Flow\Dispatching\StorableFlow;
use Shopware\Core\Framework\Event\OrderAware;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Turns a flow action into a queue message: target (order or customer), connection (the trigger's
 * connection, else the sales channel's connection with the flowBuilder module), config check,
 * connection-bound ids only on their own connection, consent. Constant work, no API call. The
 * message is delayed so that the debounced contact sync creates or refreshes the contact first.
 */
final readonly class FlowActionDispatcher
{
    public function __construct(
        private FlowTargetResolver $targets,
        private ConnectionModuleGate $gate,
        private ConnectionResolver $connections,
        private ModuleConfig $moduleConfig,
        private FlowConsentChecker $consent,
        private SyncDispatcher $dispatcher,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
        #[Autowire(param: 'mvx_active_campaign.flow.dispatch_delay_seconds')]
        private int $delaySeconds = 15,
    ) {
    }

    /**
     * @return bool true when a message was queued
     */
    public function dispatch(FlowActionType $type, StorableFlow $flow): bool
    {
        $context = ['action' => $type->value, 'flow' => $flow->getName()];
        $target = $this->targets->resolve($flow);
        if ($target === null) {
            $this->logger->debug('Flow action skipped: no customer or order with an e-mail', $context);

            return false;
        }

        $connection = $this->connectionFor($target, $flow);
        if ($connection === null) {
            $this->logger->debug('Flow action skipped: the flowBuilder module is off for the sales channel', $context + ['salesChannelId' => $target->salesChannelId]);

            return false;
        }
        $context['connectionId'] = $connection->getId();

        ['config' => $config, 'errors' => $errors] = FlowActionConfig::normalize($type, $flow->getConfig());
        if ($errors !== []) {
            $this->logger->warning('Flow action skipped: invalid config', $context + ['errors' => $errors]);

            return false;
        }
        if ($type->isConnectionBound() && ($config['connectionId'] ?? null) !== $connection->getId()) {
            $this->logger->warning('Flow action skipped: it belongs to another ActiveCampaign connection', $context + ['configConnectionId' => $config['connectionId']]);

            return false;
        }
        if ($type->needsConsent() && ($config['otherLegalBasis'] ?? false) !== true && !$this->consent->hasConsent($target)) {
            $this->logger->info('Flow action skipped: no newsletter consent', $context);

            return false;
        }

        if ($type->isCrm()) {
            $orderId = $flow->getStore(OrderAware::ORDER_ID);
            if (!\is_string($orderId) || !Uuid::isValid($orderId)) {
                $this->logger->debug('Flow action skipped: CRM actions need an order', $context);

                return false;
            }
            if (!$this->moduleConfig->isEnabled(Module::Crm, $target->salesChannelId) || !ConnectionModuleGate::allows($connection, Module::Crm)) {
                $this->logger->debug('Flow action skipped: the crm module is off for the connection', $context);

                return false;
            }
            $config['orderId'] = strtolower($orderId);
        }

        $now = $this->clock->now()->getTimestamp();
        if ($type === FlowActionType::TrackEvent) {
            if (!EventTracker::isConfigured($connection)) {
                $this->logger->warning('Flow action skipped: event tracking is not set up for the connection', $context);

                return false;
            }
            $eventName = \is_string($config['eventName'] ?? null) ? $config['eventName'] : '';
            $eventData = \is_string($config['eventData'] ?? null) ? $config['eventData'] : null;
            $this->dispatcher->dispatch(new TrackEventMessage($connection->getId(), $eventName, $target->email, $eventData, $now));

            return true;
        }

        $this->dispatcher->dispatch(
            new FlowActionMessage($connection->getId(), $type->value, $target->email, $target->contactId, $config, $now),
            $this->delaySeconds * 1000,
        );

        return true;
    }

    private function connectionFor(FlowTarget $target, StorableFlow $flow): ?ConnectionEntity
    {
        if ($target->connectionId === null) {
            return $this->gate->connectionFor(Module::FlowBuilder, $target->salesChannelId, $flow->getContext());
        }

        $connection = $this->connections->get($target->connectionId, $flow->getContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)
            || !$this->moduleConfig->isEnabled(Module::FlowBuilder, $target->salesChannelId)
            || !ConnectionModuleGate::allows($connection, Module::FlowBuilder)) {
            return null;
        }

        return $connection;
    }
}
