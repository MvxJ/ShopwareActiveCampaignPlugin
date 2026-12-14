<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Schema;

use Mvx\ActiveCampaign\Api\ConnectionTest\AccountFeature;
use Mvx\ActiveCampaign\Api\ConnectionTest\FeatureAvailability;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\CustomObject\Settings\CustomObjectSettingsProvider;
use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeInterface;
use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeRegistry;
use Mvx\ActiveCampaign\Indexer\Reindexer;

/**
 * Provisions the schemas of a connection's enabled types and, when a schema became ready (new,
 * adopted, upgraded or re-created), re-indexes the custom object records on the bulk lane, so the
 * records skipped while the schema was missing are sent (back-fill of existing wishlists and reviews).
 */
final readonly class CustomObjectSchemaSync
{
    public function __construct(
        private ConnectionClientProvider $clients,
        private SchemaProvisioner $provisioner,
        private SchemaStateStore $states,
        private CustomObjectSettingsProvider $settings,
        private CustomObjectTypeRegistry $types,
        private Reindexer $reindexer,
    ) {
    }

    /**
     * Types of the connection that need a schema: the module is on and the type enabled.
     *
     * @param list<string> $typeKeys restricts the types; empty means all
     *
     * @return list<CustomObjectTypeInterface>
     */
    public function enabledTypes(ConnectionEntity $connection, array $typeKeys = []): array
    {
        if (!$connection->isModuleToggled(Module::CustomObjects) || $connection->feature(AccountFeature::CustomObjects) === FeatureAvailability::Unavailable) {
            return [];
        }
        $settings = $this->settings->forConnection($connection->getId());

        return array_values(array_filter(
            $this->types->all(),
            static fn (CustomObjectTypeInterface $type): bool => $settings->isEnabled($type->key()) && ($typeKeys === [] || \in_array($type->key(), $typeKeys, true)),
        ));
    }

    /**
     * Provisions one type; API errors are thrown.
     *
     * @return bool true when the schema became ready
     */
    public function provision(string $connectionId, CustomObjectTypeInterface $type): bool
    {
        $before = $this->states->find($connectionId, $type->key());
        $after = $this->provisioner->ensure($this->clients->forConnection($connectionId), $connectionId, $type);

        return $after->isReady()
            && !($before !== null && $before->isReady() && $before->schemaId === $after->schemaId && $before->version === $after->version);
    }

    public function backfill(): void
    {
        $this->reindexer->reindex(['custom-object']);
    }
}
