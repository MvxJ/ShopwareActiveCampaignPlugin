<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Step;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\IntegrationMigration\Reconcile\ShopRecords;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItem;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItemStore;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationMode;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationPhase;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRun;
use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingDefinition;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\Source\SourceCatalog;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * One page of the apply of a reviewed dry run. Nothing is sent to ActiveCampaign:
 *
 *  1. adopt: the connection writes into the DeepData connection of the previous integration from now
 *     on (`deep_data_adopted`, never deleted by the plugin); the plugin's own (empty) DeepData
 *     connection is kept and reported;
 *  2. matched report lines become sync state rows with the remote id (SyncStateStore::seedRemote(),
 *     a row that already has a remote id is kept), so the next sync updates instead of creating:
 *     contacts (customers and newsletter recipients, looked up again), e-commerce customers and
 *     orders (adopt, with the previous external id), or orders skipped as already present (parallel);
 *  3. accepted fields get a field mapping to the existing ActiveCampaign field.
 */
final readonly class ApplyStep
{
    public const PAGE_SIZE = 200;

    /**
     * @param EntityRepository<\Shopware\Core\Framework\DataAbstractionLayer\EntityCollection<\Shopware\Core\Framework\DataAbstractionLayer\Entity>> $connectionRepository
     * @param EntityRepository<\Shopware\Core\Framework\DataAbstractionLayer\EntityCollection<\Shopware\Core\Framework\DataAbstractionLayer\Entity>> $mappingRepository
     */
    public function __construct(
        private Connection $connection,
        private ShopRecords $shop,
        private MigrationItemStore $items,
        private SyncStateStore $states,
        #[Autowire(service: 'activecampaign_connection.repository')]
        private EntityRepository $connectionRepository,
        #[Autowire(service: 'activecampaign_field_mapping.repository')]
        private EntityRepository $mappingRepository,
    ) {
    }

    /**
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    public function run(MigrationRun $run, \DateTimeImmutable $now): array
    {
        return match ($run->phase) {
            MigrationPhase::ApplyConnection => $this->adoptConnection($run, $now),
            MigrationPhase::ApplyItems => $this->seed($run, $now),
            MigrationPhase::ApplyFields => $this->fields($run),
            default => ['phase' => null, 'cursor' => [], 'counts' => []],
        };
    }

    /**
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private function adoptConnection(MigrationRun $run, \DateTimeImmutable $now): array
    {
        $counts = [];
        if ($run->mode === MigrationMode::Adopt && $run->legacyConnectionId !== null) {
            $row = $this->connection->fetchAssociative(
                'SELECT `deep_data_connection_id`, `deep_data_since` FROM `activecampaign_connection` WHERE `id` = :id',
                ['id' => Uuid::fromHexToBytes($run->connectionId)],
            );
            $previous = \is_array($row) && is_numeric($row['deep_data_connection_id']) ? (string) $row['deep_data_connection_id'] : null;
            $data = ['id' => $run->connectionId, 'deepDataConnectionId' => (string) $run->legacyConnectionId, 'deepDataAdopted' => true];
            if (!\is_array($row) || $row['deep_data_since'] === null) {
                $data['deepDataSince'] = $now;
            }
            Context::createCLIContext()->scope(Context::SYSTEM_SCOPE, fn (Context $context) => $this->connectionRepository->update([$data], $context));
            $counts['previousDeepDataConnectionId'] = $previous === (string) $run->legacyConnectionId ? null : $previous;
        }

        return ['phase' => MigrationPhase::ApplyConnection->next($run->mode), 'cursor' => [], 'counts' => ['applied' => $counts]];
    }

    /**
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private function seed(MigrationRun $run, \DateTimeImmutable $now): array
    {
        $kinds = match ($run->mode) {
            MigrationMode::Adopt => [MigrationItem::KIND_CONTACT, MigrationItem::KIND_CUSTOMER, MigrationItem::KIND_ORDER],
            MigrationMode::Parallel => [MigrationItem::KIND_CONTACT, MigrationItem::KIND_ORDER],
            MigrationMode::ContactsOnly => [MigrationItem::KIND_CONTACT],
        };
        $cursor = $run->cursor + ['afterId' => '', 'linked' => [], 'kept' => 0];
        $linked = \is_array($cursor['linked']) ? $cursor['linked'] : [];
        $kept = is_numeric($cursor['kept']) ? (int) $cursor['kept'] : 0;
        $items = $this->items->matchedAfter($run->id, $kinds, \is_string($cursor['afterId']) ? $cursor['afterId'] : '', self::PAGE_SIZE);

        $contactEmails = array_values(array_filter(array_map(
            static fn (array $item): ?string => $item['kind'] === MigrationItem::KIND_CONTACT && \is_string($item['email']) ? $item['email'] : null,
            $items,
        )));
        $customers = $this->shop->customersByEmail($run->connectionId, $contactEmails);
        $recipients = $this->shop->recipientsByEmail($run->connectionId, $contactEmails);

        foreach ($items as $item) {
            $remoteId = \is_string($item['remoteId']) ? $item['remoteId'] : null;
            $detail = \is_array($item['detail']) ? $item['detail'] : [];
            $email = \is_string($item['email']) ? $item['email'] : '';
            $kind = \is_string($item['kind']) ? $item['kind'] : '';
            $keys = match ($kind) {
                MigrationItem::KIND_CONTACT => [
                    ...array_map(fn (array $customer): array => [$this->key(SyncEntity::Customer, $customer['id'], $run, RemoteType::Contact), $remoteId, [], null], $customers[$email] ?? []),
                    ...array_map(fn (array $recipient): array => [$this->key(SyncEntity::NewsletterRecipient, $recipient['id'], $run, RemoteType::Contact), $remoteId, [], null], $recipients[$email] ?? []),
                ],
                MigrationItem::KIND_CUSTOMER => array_map(
                    fn (mixed $id): array => [$this->key(SyncEntity::Customer, (string) $id, $run, RemoteType::EcomCustomer), $remoteId, ['legacy' => true, 'legacyExternalId' => $detail['legacyExternalId'] ?? null], null],
                    \is_array($detail['customerIds'] ?? null) ? array_filter($detail['customerIds'], 'is_string') : [],
                ),
                default => \is_string($item['shopwareEntityId']) ? [$run->mode === MigrationMode::Adopt
                    ? [$this->key(SyncEntity::Order, $item['shopwareEntityId'], $run, RemoteType::EcomOrder), $remoteId, ['legacy' => true, 'legacyExternalId' => $detail['legacyExternalId'] ?? null, 'legacyConnectionId' => $run->legacyConnectionId], null]
                    : [$this->key(SyncEntity::Order, $item['shopwareEntityId'], $run, RemoteType::EcomOrder), null, ['legacyParallel' => true, 'legacyConnectionId' => $run->legacyConnectionId, 'legacyOrderId' => $remoteId], SkipReason::MIGRATED_LEGACY]] : [],
            };
            foreach ($keys as [$key, $id, $refs, $skip]) {
                if ($this->states->seedRemote($key, $id, $refs, $now, $skip)) {
                    $linked[$kind] = (is_numeric($linked[$kind] ?? null) ? (int) $linked[$kind] : 0) + 1;
                } else {
                    ++$kept;
                }
            }
        }

        if (\count($items) < self::PAGE_SIZE) {
            return ['phase' => MigrationPhase::ApplyItems->next($run->mode), 'cursor' => [], 'counts' => ['applied' => ['linked' => (object) $linked, 'kept' => $kept]]];
        }
        $last = $items[\count($items) - 1]['id'];

        return ['phase' => MigrationPhase::ApplyItems, 'cursor' => ['afterId' => \is_string($last) ? $last : '', 'linked' => (object) $linked, 'kept' => $kept], 'counts' => []];
    }

    /**
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private function fields(MigrationRun $run): array
    {
        $mapped = array_flip(array_values(array_filter($this->connection->fetchFirstColumn(
            'SELECT `target_field` FROM `' . FieldMappingDefinition::ENTITY_NAME . '` WHERE `connection_id` = :id AND `target_object` = :object',
            ['id' => Uuid::fromHexToBytes($run->connectionId), 'object' => TargetObject::Contact->value],
        ), 'is_string')));
        $catalog = SourceCatalog::staticEntries();
        $mappings = [];
        $position = 200;
        foreach ($this->items->iterate($run->id, MigrationItem::KIND_FIELD, MigrationItem::MATCHED) as $item) {
            $detail = \is_array($item['detail']) ? $item['detail'] : [];
            $entry = \is_string($detail['source'] ?? null) ? ($catalog[$detail['source']] ?? null) : null;
            $target = 'field:' . (\is_string($item['remoteId']) ? $item['remoteId'] : '');
            if ($entry === null || isset($mapped[$target]) || $target === 'field:') {
                continue;
            }
            $mapped[$target] = true;
            $mappings[] = [
                'connectionId' => $run->connectionId,
                'targetObject' => TargetObject::Contact->value,
                'targetField' => $target,
                'targetFieldLabel' => \is_string($detail['title'] ?? null) ? $detail['title'] : null,
                'targetFieldType' => FieldType::tryFrom(\is_string($detail['type'] ?? null) ? $detail['type'] : '')?->value,
                'sourceType' => $entry->sourceType->value,
                'sourcePath' => $entry->path,
                'direction' => MappingDirection::Out->value,
                'position' => ++$position,
                'isDefault' => false,
            ];
        }
        if ($mappings !== []) {
            $this->mappingRepository->create($mappings, Context::createCLIContext());
        }

        return ['phase' => MigrationPhase::ApplyFields->next($run->mode), 'cursor' => [], 'counts' => ['applied' => ['fields' => \count($mappings)]]];
    }

    private function key(SyncEntity $entity, string $entityId, MigrationRun $run, RemoteType $type): SyncStateKey
    {
        return new SyncStateKey($entity, $entityId, $run->connectionId, $type);
    }
}
