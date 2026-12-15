<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Detect;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\SortDirection;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomConnection;
use Mvx\ActiveCampaign\Connection\DeepData\DeepDataConnectionSynchronizer;
use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingDefinition;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Reads what other integrations left in the ActiveCampaign account (a handful of requests): the
 * DeepData connections that are not the plugin's own with their order and customer totals, the
 * contact total, the contact fields of shop integrations with the plugin source that can feed them,
 * and the tags of known integrations. Nothing is written.
 *
 * Warnings: `recent_writes` (the newest order of a connection is younger than an hour: the previous
 * integration still runs), `already_synced` (the plugin already sent e-commerce records), `no_candidate`.
 *
 * @todo sandbox: `orders[updated_date]` sorting and the date attribute of `GET /ecomOrders`
 */
final readonly class IntegrationDetector
{
    public const RECENT_WRITE_MINUTES = 60;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function detect(ActiveCampaignClient $client, string $connectionId, ?string $ownDeepDataConnectionId, \DateTimeImmutable $now): array
    {
        $warnings = [];
        $candidates = [];
        foreach ($client->ecomConnections()->list(new ListQuery())->items as $ecomConnection) {
            if (self::isOwn($ecomConnection, $connectionId, $ownDeepDataConnectionId)) {
                continue;
            }
            $candidate = $this->candidate($client, $ecomConnection, $now);
            if ($candidate['recentWrites'] === true) {
                $warnings['recent_writes'] = true;
            }
            $candidates[] = $candidate;
        }
        if ($candidates === []) {
            $warnings['no_candidate'] = true;
        }
        $synced = $this->syncedEcomRecords($connectionId);
        if ($synced > 0) {
            $warnings['already_synced'] = true;
        }

        $integrations = array_values(array_unique(array_filter(array_column($candidates, 'integration'), 'is_string')));

        return [
            'detectedAt' => $now->format(\DATE_ATOM),
            'ownDeepDataConnectionId' => is_numeric($ownDeepDataConnectionId) ? (int) $ownDeepDataConnectionId : null,
            'connections' => $candidates,
            'suggestedConnectionId' => \count($candidates) === 1 ? $candidates[0]['id'] : null,
            'contacts' => $client->contacts()->list(new ListQuery(limit: 1))->total ?? 0,
            'fields' => $this->fields($client, $connectionId),
            'tags' => $this->tags($client, $integrations),
            'syncedEcomRecords' => $synced,
            'warnings' => array_keys($warnings),
        ];
    }

    public static function isOwn(EcomConnection $ecomConnection, string $connectionId, ?string $ownDeepDataConnectionId): bool
    {
        return ($ownDeepDataConnectionId !== null && (string) $ecomConnection->id === $ownDeepDataConnectionId)
            || ($ecomConnection->service === DeepDataConnectionSynchronizer::SERVICE && strtolower($ecomConnection->externalId) === strtolower($connectionId));
    }

    /**
     * @return array<string, mixed>
     */
    private function candidate(ActiveCampaignClient $client, EcomConnection $ecomConnection, \DateTimeImmutable $now): array
    {
        $filters = ['connectionid' => $ecomConnection->id];
        $orders = $client->ecomOrders()->list(new ListQuery(limit: 1, filters: $filters, orders: ['updated_date' => SortDirection::Desc]));
        $customers = $client->ecomCustomers()->list(new ListQuery(limit: 1, filters: $filters));
        $newest = $orders->items[0] ?? null;
        $lastOrderAt = null;
        foreach (['updated_date', 'externalUpdatedDate', 'externalCreatedDate', 'tstamp', 'created_date'] as $key) {
            $value = $newest?->raw[$key] ?? null;
            if (\is_string($value) && $value !== '' && strtotime($value) !== false) {
                $lastOrderAt = new \DateTimeImmutable($value);

                break;
            }
        }
        $integration = KnownIntegrations::identify($ecomConnection);

        return [
            'id' => $ecomConnection->id,
            'service' => $ecomConnection->service,
            'externalId' => $ecomConnection->externalId,
            'name' => $ecomConnection->name,
            'integration' => $integration,
            'label' => KnownIntegrations::label($integration),
            'orders' => $orders->total ?? \count($orders->items),
            'customers' => $customers->total ?? \count($customers->items),
            'lastOrderAt' => $lastOrderAt?->format(\DATE_ATOM),
            'recentWrites' => $lastOrderAt !== null && $lastOrderAt > $now->modify('-' . self::RECENT_WRITE_MINUTES . ' minutes'),
        ];
    }

    /**
     * Fields of shop integrations that the plugin does not feed yet, with the proposed source.
     *
     * @return list<array<string, mixed>>
     */
    private function fields(ActiveCampaignClient $client, string $connectionId): array
    {
        $mapped = array_flip(array_values(array_filter($this->connection->fetchFirstColumn(
            'SELECT `target_field` FROM `' . FieldMappingDefinition::ENTITY_NAME . '` WHERE `connection_id` = :connectionId',
            ['connectionId' => Uuid::fromHexToBytes($connectionId)],
        ), 'is_string')));

        $fields = [];
        foreach ($client->fields()->all() as $field) {
            if (isset($mapped['field:' . $field->id]) || str_starts_with(strtoupper($field->personalizationTag), 'SW_')) {
                continue;
            }
            $match = KnownIntegrations::field($field->title, $field->personalizationTag);
            if (!$match['shop']) {
                continue;
            }
            $fields[] = [
                'id' => $field->id,
                'title' => $field->title,
                'perstag' => $field->personalizationTag,
                'type' => $field->type?->value,
                'integration' => $match['integration'],
                'source' => $match['source'],
            ];
        }

        return $fields;
    }

    /**
     * Tags whose name contains the name of a detected integration (reported only).
     *
     * @param list<string> $integrations
     *
     * @return array<string, int> integration => number of tags
     */
    private function tags(ActiveCampaignClient $client, array $integrations): array
    {
        $tags = [];
        foreach ($integrations as $integration) {
            $pattern = KnownIntegrations::INTEGRATIONS[$integration]['patterns'][0] ?? null;
            if ($pattern !== null) {
                $page = $client->tags()->list(new ListQuery(limit: 1, extra: ['search' => $pattern]));
                $tags[$integration] = $page->total ?? \count($page->items);
            }
        }

        return $tags;
    }

    private function syncedEcomRecords(string $connectionId): int
    {
        $count = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM `' . SyncStateStore::TABLE . '` WHERE `connection_id` = :connectionId AND `remote_type` IN (:types) AND `remote_id` IS NOT NULL',
            ['connectionId' => Uuid::fromHexToBytes($connectionId), 'types' => [RemoteType::EcomOrder->value, RemoteType::EcomCustomer->value]],
            ['types' => ArrayParameterType::STRING],
        );

        return is_numeric($count) ? (int) $count : 0;
    }
}
