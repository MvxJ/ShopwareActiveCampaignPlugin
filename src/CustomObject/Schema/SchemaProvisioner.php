<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Schema;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\ConnectionTest\AccountFeature;
use Mvx\ActiveCampaign\Api\Exception\FeatureUnavailableException;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Resource\CustomObject\CustomObjectSchema;
use Mvx\ActiveCampaign\Connection\Write\FeatureAvailabilityRecorder;
use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeInterface;
use Mvx\ActiveCampaign\CustomObject\Type\FieldDefinition;
use Mvx\ActiveCampaign\CustomObject\Type\SchemaDefinition;
use Psr\Clock\ClockInterface;

/**
 * Makes sure the ActiveCampaign schema of a type exists with every field of the type's version:
 *
 *  1. known and up to date (state row `ready` with the current version): nothing is sent;
 *  2. otherwise the stored schema id, else a schema with the type's slug (adopted, e.g. created by
 *     another shop on the same account), else a new private schema;
 *  3. an existing schema gets the missing fields (PUT with its own fields plus the missing ones).
 *     Fields are never removed and types never changed; a field the merchant removed is added again.
 *     A field with the same id but another type stops the type with status `error` (no records).
 *
 * Schemas and records are never deleted. HTTP 402/403 records the feature as unavailable.
 *
 * @todo sandbox whether PUT accepts the fields as returned by GET (?showFields=all)
 */
final readonly class SchemaProvisioner
{
    private const PAGE_LIMIT = 100;
    private const FIELD_KEYS = ['id', 'labels', 'type', 'isRequired', 'scale', 'options', 'defaultCurrency', 'description'];

    public function __construct(
        private SchemaStateStore $states,
        private FeatureAvailabilityRecorder $availability,
        private ClockInterface $clock,
    ) {
    }

    public function ensure(ActiveCampaignClient $client, string $connectionId, CustomObjectTypeInterface $type): SchemaState
    {
        $definition = $type->schema();
        $state = $this->states->find($connectionId, $type->key());
        if ($state !== null && $state->isReady() && $state->version >= $type->version()) {
            return $state;
        }

        try {
            $remote = null;
            if ($state?->schemaId !== null) {
                try {
                    $remote = $client->customObjects()->getSchema($state->schemaId);
                } catch (NotFoundException) {
                    $remote = null;
                }
            }
            $remote ??= $this->findBySlug($client, $definition->slug);
            if ($remote === null) {
                $created = $client->customObjects()->createSchema($definition->toArray());

                return $this->save($connectionId, $type, $created->id, SchemaStatus::Ready);
            }

            $error = self::conflict($remote, $definition);
            if ($error !== null) {
                return $this->save($connectionId, $type, $remote->id, SchemaStatus::Error, $error);
            }
            $update = self::upgrade($remote, $definition);
            if ($update !== null) {
                $client->customObjects()->updateSchema($remote->id, $update);
            }

            return $this->save($connectionId, $type, $remote->id, SchemaStatus::Ready);
        } catch (FeatureUnavailableException $error) {
            $this->availability->markUnavailable($connectionId, AccountFeature::CustomObjects, $error->getMessage());

            return $this->save($connectionId, $type, $state?->schemaId, SchemaStatus::Unavailable, $error->getMessage());
        }
    }

    /**
     * Records a failed provisioning (the error stays visible in the administration).
     */
    public function markFailed(string $connectionId, CustomObjectTypeInterface $type, string $error): void
    {
        $this->save($connectionId, $type, $this->states->find($connectionId, $type->key())?->schemaId, SchemaStatus::Error, $error);
    }

    /**
     * Marks the schema as missing (it was deleted in ActiveCampaign); the next provisioning looks it up again.
     */
    public function markPending(string $connectionId, CustomObjectTypeInterface $type): void
    {
        $state = $this->states->find($connectionId, $type->key());
        $this->states->save(new SchemaState($connectionId, $type->key(), null, $type->schema()->slug, $state->version ?? 0, SchemaStatus::Pending));
    }

    /**
     * Readable reason why an existing schema cannot be used, or null.
     */
    public static function conflict(CustomObjectSchema $remote, SchemaDefinition $definition): ?string
    {
        $remoteFields = self::remoteFields($remote);
        foreach ($definition->fields as $field) {
            $existing = $remoteFields[$field->normalizedId()] ?? null;
            $existingType = \is_string($existing['type'] ?? null) ? $existing['type'] : null;
            if ($existingType !== null && $existingType !== $field->type) {
                return \sprintf(
                    'The field "%s" of the ActiveCampaign schema "%s" has the type "%s", expected "%s". Rename or remove the schema in ActiveCampaign.',
                    $field->id,
                    $definition->slug,
                    $existingType,
                    $field->type,
                );
            }
        }
        foreach (\is_array($remote->raw['relationships'] ?? null) ? $remote->raw['relationships'] : [] as $relationship) {
            if (\is_array($relationship) && ($relationship['namespace'] ?? null) !== 'contacts') {
                return \sprintf('The ActiveCampaign schema "%s" is related to %s instead of contacts.', $definition->slug, \is_string($relationship['namespace'] ?? null) ? $relationship['namespace'] : 'another object');
            }
        }

        return null;
    }

    /**
     * Full schema for PUT when fields or the contact relation are missing, else null.
     *
     * @return array<string, mixed>|null
     */
    public static function upgrade(CustomObjectSchema $remote, SchemaDefinition $definition): ?array
    {
        $remoteFields = self::remoteFields($remote);
        $missing = array_values(array_filter($definition->fields, static fn (FieldDefinition $field): bool => !isset($remoteFields[$field->normalizedId()])));
        $relationships = \is_array($remote->raw['relationships'] ?? null) ? array_values(array_filter($remote->raw['relationships'], \is_array(...))) : [];
        $hasContact = false;
        foreach ($relationships as $relationship) {
            $hasContact = $hasContact || ($relationship['id'] ?? null) === SchemaDefinition::CONTACT_RELATIONSHIP;
        }
        if ($missing === [] && $hasContact) {
            return null;
        }

        $fields = array_map(
            static fn (array $field): array => array_intersect_key($field, array_flip(self::FIELD_KEYS)),
            array_values($remoteFields),
        );
        foreach ($missing as $field) {
            $fields[] = $field->toArray();
        }

        return [
            'slug' => $remote->slug,
            'labels' => ['singular' => $remote->singularLabel, 'plural' => $remote->pluralLabel],
            'fields' => $fields,
            'relationships' => $hasContact ? $relationships : [...$relationships, SchemaDefinition::relationship()],
        ];
    }

    /**
     * @return array<string, array<mixed>> keyed by normalised field id
     */
    private static function remoteFields(CustomObjectSchema $remote): array
    {
        $fields = [];
        foreach (\is_array($remote->raw['fields'] ?? null) ? $remote->raw['fields'] : [] as $field) {
            if (\is_array($field) && \is_string($field['id'] ?? null)) {
                $fields[strtolower(str_replace('-', '_', $field['id']))] = $field;
            }
        }

        return $fields;
    }

    private function findBySlug(ActiveCampaignClient $client, string $slug): ?CustomObjectSchema
    {
        $query = new ListQuery(self::PAGE_LIMIT);
        do {
            $page = $client->customObjects()->listSchemas($query);
            foreach ($page->items as $schema) {
                if ($schema->slug === $slug) {
                    // the list may omit fields
                    return \is_array($schema->raw['fields'] ?? null) ? $schema : $client->customObjects()->getSchema($schema->id);
                }
            }
            $query = $query->withOffset($query->offset + self::PAGE_LIMIT);
        } while ($page->hasMore());

        return null;
    }

    private function save(string $connectionId, CustomObjectTypeInterface $type, ?string $schemaId, SchemaStatus $status, ?string $error = null): SchemaState
    {
        $previous = $this->states->find($connectionId, $type->key());
        $state = new SchemaState(
            strtolower($connectionId),
            $type->key(),
            $schemaId,
            $type->schema()->slug,
            $status === SchemaStatus::Ready ? $type->version() : ($previous->version ?? 0),
            $status,
            $error,
            $status === SchemaStatus::Ready ? \DateTimeImmutable::createFromInterface($this->clock->now()) : $previous?->syncedAt,
        );
        $this->states->save($state);

        return $state;
    }
}
