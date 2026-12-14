<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Remote;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Metadata\MetadataRefresherInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Reads the custom contact fields of a connection with their options and list relations into the
 * cache: hourly (metadata refresh task), on demand from the administration and after a create or
 * an option sync.
 */
final readonly class FieldMetadataRefresher implements MetadataRefresherInterface
{
    public function __construct(
        private RemoteFieldStore $store,
        private ConnectionClientProvider $clientProvider,
        private ClockInterface $clock,
    ) {
    }

    public function refresh(ActiveCampaignClient $client, ConnectionEntity $connection): void
    {
        $this->refreshWith($client, $connection->getId());
    }

    /**
     * @return array<int, RemoteField>
     */
    public function refreshConnection(string $connectionId): array
    {
        return $this->refreshWith($this->clientProvider->forConnection($connectionId), $connectionId);
    }

    /**
     * @return array<int, RemoteField>
     */
    private function refreshWith(ActiveCampaignClient $client, string $connectionId): array
    {
        $fields = array_map(RemoteField::fromField(...), $client->fields()->allWithOptions());
        $this->store->replace($connectionId, $fields, $this->clock->now());

        return $this->store->all($connectionId);
    }
}
