<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Remote;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldDefinition;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Symfony\Component\Clock\ClockInterface;

/**
 * Creates custom contact fields in ActiveCampaign from the administration. A field with the same
 * personalization tag is reused (cache first, then a fresh read), so repeating a create never makes
 * a duplicate. A new field gets its options and list relations and is written to the cache.
 */
final readonly class RemoteFieldCreator
{
    public function __construct(
        private ConnectionClientProvider $clientProvider,
        private RemoteFieldStore $store,
        private FieldMetadataRefresher $refresher,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param bool $refresh read the fields from ActiveCampaign when the cache has no field with the tag
     *                      (callers that refreshed just before pass false)
     *
     * @return array{field: RemoteField, created: bool}
     */
    public function create(string $connectionId, FieldRequest $request, bool $refresh = true): array
    {
        $existing = $this->store->findByPerstag($connectionId, $request->perstag);
        if ($existing === null && $refresh) {
            $this->refresher->refreshConnection($connectionId);
            $existing = $this->store->findByPerstag($connectionId, $request->perstag);
        }
        if ($existing !== null) {
            return ['field' => $existing, 'created' => false];
        }

        $fields = $this->clientProvider->forConnection($connectionId)->fields();
        $created = $fields->create(new FieldDefinition($request->title, $request->type, $request->perstag));
        if ($request->options !== []) {
            $fields->addOptions($created->id, $request->options);
        }
        foreach ($request->listIds === [] ? [0] : $request->listIds as $listId) {
            $fields->relateToList($created->id, $listId);
        }

        $field = new RemoteField(
            $created->id,
            $created->title !== '' ? $created->title : $request->title,
            $created->type ?? $request->type,
            $created->personalizationTag !== '' ? $created->personalizationTag : $request->perstag,
            $request->options,
            $request->listIds === [] ? [0] : $request->listIds,
        );
        $this->store->save($connectionId, $field, $this->clock->now());

        return ['field' => $field, 'created' => true];
    }
}
