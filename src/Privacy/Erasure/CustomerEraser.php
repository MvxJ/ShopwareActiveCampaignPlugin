<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Contact\Insight\ContactInsightReader;
use Mvx\ActiveCampaign\Log\LogCategory;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * "Forget me": erases a person in every ActiveCampaign connection while the Shopware records stay.
 *
 *  1. remote steps per connection (RemoteErasurePlanner, RemoteErasureStepInterface) are queued from the sync state;
 *  2. the plugin's local data of the person is removed (LocalDataEraserInterface);
 *  3. the address goes on the erasure list of every connection, so later syncs skip it (ErasureGuard).
 *
 * The action is written to the event log (audited, without the address).
 */
final readonly class CustomerEraser
{
    public function __construct(
        private Connection $connection,
        private SyncStateStore $states,
        private SyncDispatcher $dispatcher,
        private LocalDataEraser $localEraser,
        private ErasureStore $erasures,
        private ContactInsightReader $insights,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
        /** @var iterable<RemoteErasureStepInterface> */
        #[AutowireIterator(RemoteErasureStepInterface::TAG)]
        private iterable $steps = [],
    ) {
    }

    /**
     * @return array{mode: string, queued: array<string, int>, local: array<string, int>, connections: int}
     */
    public function erase(ErasureSubject $subject, ContactDeleteMode $mode, ErasureSource $source): array
    {
        $now = $this->clock->now();
        $connectionIds = array_values(array_filter(
            $this->connection->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `activecampaign_connection`'),
            \is_string(...),
        ));

        $states = [];
        foreach ([SyncEntity::Customer->value => $subject->customerIds, SyncEntity::NewsletterRecipient->value => $subject->recipientIds, SyncEntity::Order->value => $subject->orderIds] as $entity => $ids) {
            if ($ids !== []) {
                array_push($states, ...$this->states->findForEntities(SyncEntity::from($entity), $ids));
            }
        }

        $queued = [];
        foreach ($connectionIds as $connectionId) {
            $messages = RemoteErasurePlanner::plan(
                $connectionId,
                array_values(array_filter($states, static fn (SyncStateRecord $state): bool => $state->connectionId === $connectionId)),
                $this->remoteContactIds($connectionId, $subject),
                $mode,
                $subject->emails[0] ?? '',
            );
            foreach ($this->steps as $step) {
                array_push($messages, ...$step->messages($connectionId, $subject, $mode));
            }
            foreach ($messages as $message) {
                $this->dispatcher->dispatch($message);
                $type = (new \ReflectionClass($message))->getShortName();
                $queued[$type] = ($queued[$type] ?? 0) + 1;
            }
            foreach ($subject->customerIds as $customerId) {
                $this->insights->forget($connectionId, $customerId);
            }
        }

        $local = $this->localEraser->erase($subject, $now);
        foreach ($subject->emails as $email) {
            $this->erasures->record($connectionIds, $email, $mode, $source, $now);
        }

        $this->logger->info('Personal data erased: {mode}', [
            'audit' => true,
            'category' => LogCategory::Privacy->value,
            'code' => 'erasure',
            'mode' => $mode->value,
            'source' => $source->value,
            'customers' => \count($subject->customerIds),
            'queued' => $queued,
            'local' => $local,
        ]);

        return ['mode' => $mode->value, 'queued' => $queued, 'local' => $local, 'connections' => \count($connectionIds)];
    }

    /**
     * @return list<string>
     */
    private function remoteContactIds(string $connectionId, ErasureSubject $subject): array
    {
        if ($subject->emails === [] && $subject->customerIds === []) {
            return [];
        }

        return array_values(array_filter($this->connection->fetchFirstColumn(
            'SELECT `remote_id` FROM `activecampaign_remote_contact`
             WHERE `connection_id` = :connection AND (`email` IN (:emails) OR `customer_id` IN (:customers))',
            [
                'connection' => Uuid::fromHexToBytes($connectionId),
                'emails' => $subject->emails,
                'customers' => array_map(Uuid::fromHexToBytes(...), $subject->customerIds),
            ],
            ['emails' => ArrayParameterType::STRING, 'customers' => ArrayParameterType::BINARY],
        ), \is_string(...)));
    }
}
