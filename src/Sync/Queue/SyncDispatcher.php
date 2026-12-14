<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

use Mvx\ActiveCampaign\Sync\Engine\SyncProcessorRegistry;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\StampInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

/**
 * Entry point for indexers, subscribers, the retry task and the administration: turns record ids
 * into queue messages. Live messages are delayed by the debounce time so that a burst of changes
 * settles before the single send; bulk messages go to the bulk transport.
 */
final readonly class SyncDispatcher
{
    /** @var array<string, class-string<AbstractSyncRecordsMessage>> */
    private const MESSAGES = [
        RemoteType::Contact->value => SyncContactMessage::class,
        RemoteType::EcomCustomer->value => SyncEcomCustomerMessage::class,
        RemoteType::EcomOrder->value => SyncOrderMessage::class,
        RemoteType::Product->value => SyncProductMessage::class,
        RemoteType::Account->value => SyncAccountMessage::class,
        RemoteType::Deal->value => SyncDealMessage::class,
        RemoteType::CustomObjectRecord->value => SyncCustomObjectMessage::class,
    ];

    public function __construct(
        private MessageBusInterface $bus,
        private SyncProcessorRegistry $registry,
        #[Autowire(param: 'mvx_active_campaign.sync.debounce_seconds')]
        private int $debounceSeconds,
    ) {
    }

    public static function supports(RemoteType $remoteType): bool
    {
        return isset(self::MESSAGES[$remoteType->value]);
    }

    /**
     * @param list<string> $entityIds hex ids
     *
     * @return int number of messages dispatched
     */
    public function dispatchRecords(SyncEntity $entity, RemoteType $remoteType, string $connectionId, array $entityIds, Lane $lane = Lane::Live): int
    {
        $entityIds = array_values(array_unique($entityIds));
        if ($entityIds === []) {
            return 0;
        }

        if ($lane === Lane::Bulk && $this->registry->bulkWriter($entity, $remoteType) !== null) {
            foreach (array_chunk($entityIds, BulkSyncMessage::MAX_IDS) as $chunk) {
                $this->dispatch(new BulkSyncMessage($connectionId, $entity, $remoteType, $chunk));
            }

            return (int) ceil(\count($entityIds) / BulkSyncMessage::MAX_IDS);
        }

        return $this->dispatchRecordMessages($remoteType, $entity, $connectionId, $entityIds, $lane);
    }

    /**
     * Record messages (one write per record) also on the bulk lane, without the bulk writer.
     *
     * @param list<string> $entityIds hex ids
     */
    public function dispatchRecordMessages(RemoteType $remoteType, SyncEntity $entity, string $connectionId, array $entityIds, Lane $lane): int
    {
        $entityIds = array_values(array_unique($entityIds));
        if ($entityIds === []) {
            return 0;
        }

        $class = self::MESSAGES[$remoteType->value] ?? throw new \InvalidArgumentException(\sprintf('No sync message for remote type %s.', $remoteType->value));
        foreach (array_chunk($entityIds, AbstractSyncRecordsMessage::MAX_IDS) as $chunk) {
            $this->dispatch(new $class($connectionId, $entity, $chunk, $lane), $lane === Lane::Live ? $this->debounceSeconds * 1000 : 0);
        }

        return (int) ceil(\count($entityIds) / AbstractSyncRecordsMessage::MAX_IDS);
    }

    /**
     * Dispatches a message of the plugin to its lane, optionally delayed.
     */
    public function dispatch(ActiveCampaignMessageInterface $message, int $delayMs = 0): Envelope
    {
        /** @var list<StampInterface> $stamps */
        $stamps = [];
        if ($delayMs > 0) {
            $stamps[] = new DelayStamp($delayMs);
        }

        if (self::lane($message) === Lane::Bulk) {
            $stamps[] = new TransportNamesStamp([QueueName::BULK]);
        }

        return $this->bus->dispatch($message, $stamps);
    }

    public static function lane(ActiveCampaignMessageInterface $message): Lane
    {
        return match (true) {
            $message instanceof AbstractSyncRecordsMessage => $message->lane,
            $message instanceof BulkSyncMessage, $message instanceof BulkImportStatusMessage, $message instanceof BulkLaneMessageInterface => Lane::Bulk,
            default => Lane::Live,
        };
    }
}
