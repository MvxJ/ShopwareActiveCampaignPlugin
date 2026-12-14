<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Field;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Contact\Request\ContactRequestFactory;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Mvx\ActiveCampaign\Sync\Payload\BuiltPayload;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Framework\Context;

/**
 * The contact payload of one customer or newsletter recipient exactly as the sync sends it: built
 * by the production builder through PayloadFactory (same context as indexer and queue handler) and
 * read by ContactRequestFactory, like the writer. Warnings come from the field cache only.
 */
final readonly class ContactPayloadPreview
{
    public function __construct(
        private PayloadFactory $payloads,
        private ContactRequestFactory $requests,
        private SyncStateStore $states,
        private RemoteFieldStore $fields,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(ConnectionEntity $connection, SyncEntity $entity, string $entityId): array
    {
        $entityId = strtolower($entityId);
        $built = $this->payloads->build($entity, RemoteType::Contact, [$entityId], $connection, Context::createCLIContext())[$entityId] ?? null;
        $state = $this->states->find(new SyncStateKey($entity, $entityId, $connection->getId(), RemoteType::Contact));
        $result = [
            'entity' => $entity->value,
            'entityId' => $entityId,
            'found' => $built !== null,
            'skipReason' => null,
            'request' => null,
            'lists' => [],
            'consent' => null,
            'note' => null,
            'hash' => null,
            'storedHash' => $state?->payloadHash,
            'wouldBeSent' => false,
            'warnings' => [],
        ];
        if (!$built instanceof BuiltPayload) {
            $result['skipReason'] = $built?->code;

            return $result;
        }

        $request = $this->requests->fromPayload($built->payload);
        $lists = [];
        foreach ($request->lists as $listId => $status) {
            $lists[] = ['list' => (string) $listId, 'status' => $status->value];
        }

        return [
            'request' => $request->contact->toArray(),
            'lists' => $lists,
            'consent' => $request->consent->value,
            'note' => $request->noteUrl,
            'hash' => $built->hash,
            'wouldBeSent' => $built->hash !== $state?->payloadHash,
            'warnings' => $this->warnings($connection->getId(), $request->contact->fieldValues),
        ] + $result;
    }

    /**
     * @param array<int, string> $values
     *
     * @return list<array{code: string, field: int, value: string}>
     */
    private function warnings(string $connectionId, array $values): array
    {
        $fields = $this->fields->all($connectionId);
        $warnings = [];
        foreach ($values as $fieldId => $value) {
            $field = $fields[$fieldId] ?? null;
            if ($field === null) {
                $warnings[] = ['code' => 'unknown_field', 'field' => $fieldId, 'value' => $value];

                continue;
            }
            if ($field->options === [] || $value === '') {
                continue;
            }
            $parts = \in_array($field->type, [FieldType::Multiselect, FieldType::Checkbox], true)
                ? array_filter(explode('||', $value), static fn (string $part): bool => $part !== '')
                : [$value];
            foreach ($parts as $part) {
                if (!\array_key_exists($part, $field->options)) {
                    $warnings[] = ['code' => 'unknown_option', 'field' => $fieldId, 'value' => $part];
                }
            }
        }

        return $warnings;
    }
}
