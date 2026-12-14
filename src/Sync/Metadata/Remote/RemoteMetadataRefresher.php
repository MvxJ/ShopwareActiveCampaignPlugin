<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Metadata\Remote;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Metadata\MetadataRefresherInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Refreshes the metadata cache (lists, automations) of a connection: hourly through the metadata
 * refresh task and on demand from the administration. At most RemoteMetadataStore::MAX_RESULTS
 * times ten objects per kind are kept.
 */
final readonly class RemoteMetadataRefresher implements MetadataRefresherInterface
{
    private const MAX_ITEMS = RemoteMetadataStore::MAX_RESULTS * 10;

    public function __construct(
        private RemoteMetadataStore $store,
        private ConnectionClientProvider $clients,
        private ClockInterface $clock,
    ) {
    }

    public function refresh(ActiveCampaignClient $client, ConnectionEntity $connection): void
    {
        foreach (RemoteMetadataKind::cases() as $kind) {
            $this->refreshKind($client, $connection->getId(), $kind);
        }
    }

    public function refreshConnection(string $connectionId): void
    {
        $client = $this->clients->forConnection($connectionId);
        foreach (RemoteMetadataKind::cases() as $kind) {
            $this->refreshKind($client, $connectionId, $kind);
        }
    }

    public function refreshKind(ActiveCampaignClient $client, string $connectionId, RemoteMetadataKind $kind): void
    {
        $items = [];
        $source = match ($kind) {
            RemoteMetadataKind::List => (static function () use ($client): \Generator {
                foreach ($client->lists()->iterate(new ListQuery(100)) as $list) {
                    yield new RemoteMetadataItem((string) $list->id, $list->name);
                }
            })(),
            RemoteMetadataKind::Automation => (static function () use ($client): \Generator {
                foreach ($client->automations()->iterate(new ListQuery(100)) as $automation) {
                    $id = $automation['id'] ?? null;
                    $name = $automation['name'] ?? null;
                    $status = $automation['status'] ?? null;
                    if (is_numeric($id) && \is_string($name)) {
                        yield new RemoteMetadataItem((string) $id, $name, \is_scalar($status) ? (string) $status : null);
                    }
                }
            })(),
        };
        foreach ($source as $item) {
            $items[] = $item;
            if (\count($items) >= self::MAX_ITEMS) {
                break;
            }
        }

        $this->store->replace($connectionId, $kind, $items, $this->clock->now());
    }
}
