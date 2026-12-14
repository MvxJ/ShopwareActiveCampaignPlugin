<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Metadata\Remote;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Metadata\MetadataRefresherInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Refreshes the metadata cache (lists, automations, contact scores) of a connection: hourly through the metadata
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
            if ($kind->isCrm()) {
                continue;
            }
            // scores are only needed by the Rule Builder conditions
            if ($kind !== RemoteMetadataKind::Score || ConnectionModuleGate::allows($connection, Module::RuleBuilder)) {
                $this->refreshKind($client, $connection->getId(), $kind);
            }
        }
    }

    /**
     * @param list<RemoteMetadataKind> $kinds
     */
    public function refreshConnection(string $connectionId, array $kinds = [RemoteMetadataKind::List, RemoteMetadataKind::Automation]): void
    {
        $client = $this->clients->forConnection($connectionId);
        foreach ($kinds as $kind) {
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
            // contact scores only (deal scores do not apply to customers)
            // @todo sandbox the reltype values of GET /scores
            RemoteMetadataKind::Score => (static function () use ($client): \Generator {
                foreach ($client->scores()->iterate(new ListQuery(100)) as $score) {
                    $id = $score['id'] ?? null;
                    $name = $score['name'] ?? null;
                    $type = $score['reltype'] ?? 'contact';
                    if (is_numeric($id) && \is_string($name) && \in_array($type, ['contact', 'subscriber'], true)) {
                        yield new RemoteMetadataItem((string) $id, $name, isset($score['status']) && \is_scalar($score['status']) ? (string) $score['status'] : null);
                    }
                }
            })(),
            default => throw new \InvalidArgumentException('CRM metadata is refreshed by the CRM metadata refresher.'),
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
