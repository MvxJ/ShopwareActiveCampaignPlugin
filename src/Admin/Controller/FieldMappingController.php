<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Contact\Field\ContactPayloadPreview;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Indexer\Reindexer;
use Mvx\ActiveCampaign\Mapping\Field\Defaults\DefaultFieldMappingCreator;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingChangeListener;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldMetadataRefresher;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldOptionSynchronizer;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldRequest;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteField;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldCreator;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Mvx\ActiveCampaign\Mapping\Field\Source\SourceCatalog;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Field mapping of a connection: sources, cached ActiveCampaign fields, creating fields and
 * options, default mappings, the payload preview and the resync prompt. The mappings themselves
 * are written through the DAL (activecampaign_field_mapping).
 */
#[Route(path: '/api/_action/mvx-active-campaign/field-mapping/{connectionId}', defaults: ['_routeScope' => ['api']])]
final readonly class FieldMappingController
{
    public function __construct(
        private ConnectionResolver $resolver,
        private SourceCatalog $catalog,
        private RemoteFieldStore $fields,
        private FieldMetadataRefresher $refresher,
        private RemoteFieldCreator $creator,
        private FieldOptionSynchronizer $options,
        private DefaultFieldMappingCreator $defaults,
        private ContactPayloadPreview $preview,
        private Reindexer $reindexer,
        private FieldMappingChangeListener $changes,
    ) {
    }

    #[Route(path: '/sources', name: 'api.action.mvx-active-campaign.field-mapping.sources', defaults: ['_acl' => ['activecampaign_field_mapping:read']], methods: ['GET'])]
    public function sources(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, fn (): JsonResponse => new JsonResponse([
            'sources' => array_map(static fn ($entry): array => $entry->toArray(), $this->catalog->entries()),
        ]));
    }

    #[Route(path: '/fields', name: 'api.action.mvx-active-campaign.field-mapping.fields', defaults: ['_acl' => ['activecampaign_field_mapping:read']], methods: ['GET'])]
    public function fields(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, fn (ConnectionEntity $connection): JsonResponse => $this->fieldList($connection->getId()));
    }

    #[Route(path: '/fields/refresh', name: 'api.action.mvx-active-campaign.field-mapping.fields.refresh', defaults: ['_acl' => ['activecampaign_field_mapping:read']], methods: ['POST'])]
    public function refresh(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection): JsonResponse {
            $this->refresher->refreshConnection($connection->getId());

            return $this->fieldList($connection->getId());
        });
    }

    /**
     * Body: {title, type, perstag?, options?: [{value, label}], listIds?: [int]}. A field with the
     * same personalization tag is returned instead of a new one (`created: false`).
     */
    #[Route(path: '/fields', name: 'api.action.mvx-active-campaign.field-mapping.fields.create', defaults: ['_acl' => ['activecampaign_field_mapping:create']], methods: ['POST'])]
    public function createField(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($request): JsonResponse {
            try {
                $fieldRequest = FieldRequest::fromArray($request->request->all());
            } catch (\InvalidArgumentException $e) {
                return self::error($e->getMessage(), Response::HTTP_BAD_REQUEST);
            }
            $result = $this->creator->create($connection->getId(), $fieldRequest);

            return new JsonResponse(['field' => $result['field']->toArray(), 'created' => $result['created']]);
        });
    }

    /**
     * Body: {sourcePath} of a select custom field. Adds the missing options, never removes any.
     */
    #[Route(path: '/fields/{fieldId}/options/sync', name: 'api.action.mvx-active-campaign.field-mapping.fields.options', defaults: ['_acl' => ['activecampaign_field_mapping:update']], methods: ['POST'], requirements: ['fieldId' => '\d+'])]
    public function syncOptions(string $connectionId, int $fieldId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($fieldId, $request): JsonResponse {
            $field = $this->fields->find($connection->getId(), $fieldId);
            $sourcePath = $request->request->getString('sourcePath');
            $source = null;
            foreach ($this->catalog->entries() as $entry) {
                if ($entry->path === $sourcePath) {
                    $source = $entry;
                }
            }
            if ($field === null || $source === null || $source->options === []) {
                return self::error('Unknown field or source without options.', Response::HTTP_BAD_REQUEST);
            }
            try {
                $added = $this->options->sync($connection->getId(), $field, $source->options);
            } catch (\InvalidArgumentException $e) {
                return self::error($e->getMessage(), Response::HTTP_BAD_REQUEST);
            }

            return new JsonResponse(['added' => \count($added), 'field' => $this->fields->find($connection->getId(), $fieldId)?->toArray()]);
        });
    }

    #[Route(path: '/defaults', name: 'api.action.mvx-active-campaign.field-mapping.defaults', defaults: ['_acl' => ['activecampaign_field_mapping:create']], methods: ['POST'])]
    public function defaults(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, fn (ConnectionEntity $connection): JsonResponse => new JsonResponse([
            'created' => $this->defaults->create($connection->getId()),
        ]));
    }

    /**
     * Body: {customerId} or {newsletterRecipientId}. Uses the saved mappings.
     */
    #[Route(path: '/preview', name: 'api.action.mvx-active-campaign.field-mapping.preview', defaults: ['_acl' => ['activecampaign_field_mapping:read']], methods: ['POST'])]
    public function preview(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($request): JsonResponse {
            $customerId = $request->request->getString('customerId');
            $recipientId = $request->request->getString('newsletterRecipientId');
            [$entity, $id] = $customerId !== '' ? [SyncEntity::Customer, $customerId] : [SyncEntity::NewsletterRecipient, $recipientId];
            if (!Uuid::isValid($id)) {
                return self::error('Choose a customer or a newsletter recipient.', Response::HTTP_BAD_REQUEST);
            }

            return new JsonResponse($this->preview->preview($connection, $entity, $id));
        });
    }

    /**
     * Body: {dismiss?: bool}. Without dismiss, starts a contact reindex (only contacts whose payload
     * changed are sent, on the bulk lane). Either way the prompt is cleared.
     */
    #[Route(path: '/resync', name: 'api.action.mvx-active-campaign.field-mapping.resync', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function resync(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($request): JsonResponse {
            $started = $request->request->getBoolean('dismiss')
                ? []
                : $this->reindexer->reindex(['contact'], [ActiveCampaignContactIndexer::OPTION_ECOM_CUSTOMER]);
            $this->changes->clear($connection->getId());

            return new JsonResponse(['started' => $started]);
        });
    }

    private function fieldList(string $connectionId): JsonResponse
    {
        return new JsonResponse([
            'fields' => array_values(array_map(static fn (RemoteField $field): array => $field->toArray(), $this->fields->all($connectionId))),
            'fetchedAt' => $this->fields->lastFetchedAt($connectionId)?->format(\DateTimeInterface::ATOM),
        ]);
    }

    /**
     * @param callable(ConnectionEntity): JsonResponse $action
     */
    private function withConnection(string $connectionId, callable $action): JsonResponse
    {
        $connection = Uuid::isValid($connectionId) ? $this->resolver->get(strtolower($connectionId), Context::createCLIContext()) : null;
        if ($connection === null) {
            return self::error('Unknown connection id.', Response::HTTP_NOT_FOUND);
        }

        try {
            return $action($connection);
        } catch (ConnectionUnavailableException $e) {
            return self::error($e->getMessage(), Response::HTTP_CONFLICT, 'CONNECTION_UNAVAILABLE');
        } catch (ActiveCampaignApiException $e) {
            $titles = $e->getErrorTitles();

            return self::error($titles === [] ? $e->getMessage() : implode(' ', $titles), Response::HTTP_UNPROCESSABLE_ENTITY, 'ACTIVECAMPAIGN_ERROR');
        }
    }

    private static function error(string $detail, int $status, string $code = 'INVALID_REQUEST'): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'detail' => $detail]]], $status);
    }
}
