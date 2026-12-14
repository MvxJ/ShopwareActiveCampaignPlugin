<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Metadata;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\PermanentApiException;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Resource\Crud\CrudResourceType;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Metadata\MetadataRefresherInterface;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataItem;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataKind;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataStore;
use Psr\Clock\ClockInterface;

/**
 * Caches the CRM objects of a connection for the administration (selects of the CRM card, the
 * field mapping and the flow actions): pipelines, stages (parent = pipeline), users, task types
 * and the custom fields of deals and accounts (status = field type). Hourly for connections with
 * the CRM module, and on demand. A kind the account cannot read (permanent error) is left as it is.
 */
final readonly class CrmMetadataRefresher implements MetadataRefresherInterface
{
    public const KINDS = [
        RemoteMetadataKind::Pipeline,
        RemoteMetadataKind::Stage,
        RemoteMetadataKind::User,
        RemoteMetadataKind::TaskType,
        RemoteMetadataKind::DealField,
        RemoteMetadataKind::AccountField,
    ];
    private const MAX_ITEMS = RemoteMetadataStore::MAX_RESULTS * 10;

    public function __construct(
        private RemoteMetadataStore $store,
        private ConnectionClientProvider $clients,
        private ClockInterface $clock,
    ) {
    }

    public function refresh(ActiveCampaignClient $client, ConnectionEntity $connection): void
    {
        if (ConnectionModuleGate::allows($connection, Module::Crm)) {
            $this->refreshAll($client, $connection->getId());
        }
    }

    public function refreshConnection(string $connectionId): void
    {
        $this->refreshAll($this->clients->forConnection($connectionId), $connectionId);
    }

    private function refreshAll(ActiveCampaignClient $client, string $connectionId): void
    {
        foreach (self::KINDS as $kind) {
            try {
                $items = [];
                foreach ($this->fetch($client, $kind) as $item) {
                    $items[] = $item;
                    if (\count($items) >= self::MAX_ITEMS) {
                        break;
                    }
                }
                $this->store->replace($connectionId, $kind, $items, $this->clock->now());
            } catch (PermanentApiException) {
                // e.g. no permission for users or a plan without custom deal fields
            }
        }
    }

    /**
     * @return \Generator<int, RemoteMetadataItem>
     */
    private function fetch(ActiveCampaignClient $client, RemoteMetadataKind $kind): \Generator
    {
        $query = new ListQuery(100);
        if ($kind === RemoteMetadataKind::User) {
            foreach ($client->users()->list($query)->items as $user) {
                $name = trim(($user->firstName ?? '') . ' ' . ($user->lastName ?? ''));
                yield new RemoteMetadataItem((string) $user->id, ($name !== '' ? $name : $user->username) . ' <' . $user->email . '>');
            }

            return;
        }
        [$type, $label, $status, $parent] = match ($kind) {
            RemoteMetadataKind::Pipeline => [CrudResourceType::Pipelines, 'title', null, null],
            RemoteMetadataKind::Stage => [CrudResourceType::Stages, 'title', null, 'group'],
            RemoteMetadataKind::TaskType => [CrudResourceType::TaskTypes, 'title', null, null],
            RemoteMetadataKind::DealField => [CrudResourceType::DealFields, 'fieldLabel', 'fieldType', null],
            RemoteMetadataKind::AccountField => [CrudResourceType::AccountFields, 'fieldLabel', 'fieldType', null],
            default => throw new \InvalidArgumentException('Not a CRM metadata kind: ' . $kind->value),
        };
        foreach ($client->resource($type)->iterate($query) as $row) {
            $id = $row['id'] ?? null;
            $name = $row[$label] ?? null;
            if (!is_numeric($id) || !\is_string($name)) {
                continue;
            }
            yield new RemoteMetadataItem(
                (string) $id,
                $name,
                $status !== null && \is_scalar($row[$status] ?? null) ? (string) $row[$status] : null,
                $parent !== null && \is_scalar($row[$parent] ?? null) ? (string) $row[$parent] : null,
            );
        }
    }
}
