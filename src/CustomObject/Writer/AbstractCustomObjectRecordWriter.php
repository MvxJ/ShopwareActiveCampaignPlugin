<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Writer;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\ConnectionTest\AccountFeature;
use Mvx\ActiveCampaign\Api\Exception\FeatureUnavailableException;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Connection\Write\FeatureAvailabilityRecorder;
use Mvx\ActiveCampaign\Contact\Remote\ContactIdResolver;
use Mvx\ActiveCampaign\CustomObject\Payload\AbstractCustomObjectPayloadBuilder;
use Mvx\ActiveCampaign\CustomObject\Schema\ProvisionCustomObjectSchemaMessage;
use Mvx\ActiveCampaign\CustomObject\Schema\SchemaProvisioner;
use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeRegistry;
use Mvx\ActiveCampaign\CustomObject\Type\SchemaDefinition;
use Mvx\ActiveCampaign\Sync\Engine\RemoteWriterInterface;
use Mvx\ActiveCampaign\Sync\Engine\SkipRecordException;
use Mvx\ActiveCampaign\Sync\Engine\WriteResult;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;

/**
 * Upserts a custom object record by its external id (the Shopware id), related to the contact of
 * the customer (the contact of the record's last write, else ContactIdResolver: the contact sync's id,
 * else contact/sync with the e-mail only).
 * ActiveCampaign has no batch endpoint for records. Remote references: `schemaId`, `contactId`.
 *
 *  - 402/403: the plan lacks custom objects; the feature is recorded as unavailable (the connection
 *    keeps its status) and the record is skipped (module_disabled), not failed;
 *  - 404: the schema was deleted in ActiveCampaign; it is marked missing, provisioning is queued and
 *    the record is skipped until the re-created schema is ready (the back-fill sends it again).
 */
abstract readonly class AbstractCustomObjectRecordWriter implements RemoteWriterInterface
{
    public function __construct(
        private ContactIdResolver $contacts,
        private CustomObjectTypeRegistry $types,
        private SchemaProvisioner $provisioner,
        private FeatureAvailabilityRecorder $availability,
        private SyncDispatcher $dispatcher,
    ) {
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::CustomObjectRecord;
    }

    public function write(ActiveCampaignClient $client, SyncStateKey $key, array $payload, ?SyncStateRecord $state): WriteResult
    {
        $schemaId = \is_string($payload['schemaId'] ?? null) ? $payload['schemaId'] : throw new \UnexpectedValueException('The custom object payload has no schema id.');
        $externalId = \is_string($payload['externalId'] ?? null) ? $payload['externalId'] : $key->entityId;
        /** @var list<array{id: string, value: mixed}> $fields */
        $fields = \is_array($payload['fields'] ?? null) ? array_values($payload['fields']) : [];

        try {
            $knownContact = $state?->remoteRefs['contactId'] ?? null;
            $contactId = is_numeric($knownContact) ? (int) $knownContact : $this->contacts->resolve(
                $client,
                $key->connectionId,
                \is_string($payload['customerId'] ?? null) ? $payload['customerId'] : null,
                \is_string($payload['email'] ?? null) ? $payload['email'] : '',
            );
            $recordId = $client->customObjects()->upsertRecord($schemaId, $externalId, $fields, [SchemaDefinition::CONTACT_RELATIONSHIP => [(string) $contactId]]);
        } catch (FeatureUnavailableException $error) {
            $this->availability->markUnavailable($key->connectionId, AccountFeature::CustomObjects, $error->getMessage());

            throw new SkipRecordException(SkipReason::MODULE_DISABLED, $error->getMessage(), $error);
        } catch (NotFoundException $error) {
            $type = $this->types->forEntity($key->entity);
            if ($type !== null) {
                $this->provisioner->markPending($key->connectionId, $type);
                $this->dispatcher->dispatch(new ProvisionCustomObjectSchemaMessage($key->connectionId, [$type->key()]));
            }

            throw new SkipRecordException(AbstractCustomObjectPayloadBuilder::SKIP_SCHEMA_MISSING, $error->getMessage(), $error);
        }

        return new WriteResult($recordId !== '' ? $recordId : $externalId, ['schemaId' => $schemaId, 'contactId' => (string) $contactId]);
    }
}
