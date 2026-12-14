<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Trigger;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Webhook\Event\ActiveCampaignWebhookReceivedEvent;
use Mvx\ActiveCampaign\Webhook\Inbound\ContactRecordFinder;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\SalesChannelApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Turns processed webhook events into Flow Builder triggers, in the queue worker after the webhook's
 * writes: one flow event per sales channel of the connection that has a customer with the contact's
 * e-mail (registered customers before guests, oldest first) and the flowBuilder module on. Contacts
 * without a customer (newsletter recipients only) start no flow. Deliveries are deduplicated by the
 * webhook inbox; the plugin's own writes (api source) are never delivered, so a flow that adds the
 * tag it was triggered by does not loop.
 */
final readonly class WebhookFlowBridge implements EventSubscriberInterface
{
    public function __construct(
        private ContactRecordFinder $finder,
        private ConnectionResolver $connections,
        private ModuleConfig $moduleConfig,
        private Connection $db,
        private EventDispatcherInterface $dispatcher,
        private SyncStateStore $syncStates,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ActiveCampaignWebhookReceivedEvent::class => 'onWebhook'];
    }

    public function onWebhook(ActiveCampaignWebhookReceivedEvent $event): void
    {
        $class = FlowTriggerCollector::TRIGGERS[$event->type] ?? null;
        if ($class === null || !$this->moduleConfig->isEnabled(Module::FlowBuilder)) {
            return;
        }
        $connection = $this->connections->get($event->connectionId, $event->context);
        if ($connection === null || !ConnectionModuleGate::allows($connection, Module::FlowBuilder)) {
            return;
        }

        $payload = WebhookPayload::fromArray($event->data);
        $deal = \is_array($event->data['deal'] ?? null) ? $event->data['deal'] : [];
        $contactId = $payload->contactId ?? self::str($deal, 'contactid') ?? self::str($deal, 'contact_id');
        if ($contactId === null) {
            return;
        }
        $contact = $this->finder->find($event->connectionId, $contactId, $payload->email);
        if ($contact === null || $contact->customerIds === []) {
            $this->logger->debug('Webhook flow trigger skipped: no customer for the contact', ['connectionId' => $event->connectionId, 'type' => $event->type]);

            return;
        }

        $values = [
            'listId' => $payload->listId,
            'source' => $payload->source,
            'tagName' => $payload->tag,
            'dealId' => self::str($deal, 'id'),
            'dealTitle' => self::str($deal, 'title'),
            'stageId' => self::str($deal, 'stage') ?? self::str($deal, 'stageid'),
            'previousStageId' => self::str($deal, 'old_stage') ?? self::str($deal, 'previous_stage'),
            'pipelineId' => self::str($deal, 'pipeline') ?? self::str($deal, 'pipelineid'),
            'status' => self::str($deal, 'status'),
            'orderId' => $this->orderOfDeal($event->connectionId, self::str($deal, 'id')),
        ];

        foreach ($this->customersPerChannel($contact->customerIds) as $customer) {
            if (!$this->moduleConfig->isEnabled(Module::FlowBuilder, $customer['channel'])) {
                continue;
            }
            $flowEvent = new $class(
                new Context(new SalesChannelApiSource($customer['channel'])),
                $customer['id'],
                $customer['channel'],
                $customer['email'],
                $customer['name'],
                $event->connectionId,
                $contactId,
                $values,
            );
            $this->dispatcher->dispatch($flowEvent, $flowEvent->getName());
        }
    }

    private function orderOfDeal(string $connectionId, ?string $dealId): ?string
    {
        if ($dealId === null) {
            return null;
        }
        foreach ($this->syncStates->findByRemoteId($connectionId, RemoteType::Deal, $dealId) as $state) {
            if ($state->entity === SyncEntity::Order) {
                return $state->entityId;
            }
        }

        return null;
    }

    /**
     * @param list<string> $customerIds ordered: registered before guests, oldest first
     *
     * @return list<array{id: string, channel: string, email: string, name: string}> the first customer of each sales channel
     */
    private function customersPerChannel(array $customerIds): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`sales_channel_id`)) AS `channel`, LOWER(`email`) AS `email`, TRIM(CONCAT(`first_name`, \' \', `last_name`)) AS `name`
             FROM `customer` WHERE `id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($customerIds)],
            ['ids' => ArrayParameterType::BINARY],
        );
        $byId = array_column($rows, null, 'id');
        $result = [];
        foreach ($customerIds as $id) {
            $row = $byId[$id] ?? null;
            if (!\is_array($row) || !\is_string($row['channel']) || isset($result[$row['channel']])) {
                continue;
            }
            $result[$row['channel']] = ['id' => $id, 'channel' => $row['channel'], 'email' => self::str($row, 'email') ?? '', 'name' => self::str($row, 'name') ?? ''];
        }

        return array_values($result);
    }

    /**
     * @param array<mixed> $data
     */
    private static function str(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return \is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
