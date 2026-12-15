<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Crm\Metadata\CrmMetadataRefresher;
use Mvx\ActiveCampaign\Flow\Config\FlowActionConfig;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingProvider;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldMetadataRefresher;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataItem;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataKind;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataRefresher;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataStore;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Data of the Flow Builder action modals: connections with the flowBuilder module, cached lists,
 * automations and contact fields of a connection (with a flag for fields that a field mapping
 * writes) and a synchronous refresh of the caches.
 */
#[Route(path: '/api/_action/mvx-active-campaign/flow', defaults: ['_routeScope' => ['api']])]
final readonly class FlowMetadataController
{
    public function __construct(
        private Connection $db,
        private ConnectionResolver $resolver,
        private RemoteMetadataStore $metadata,
        private RemoteMetadataRefresher $metadataRefresher,
        private RemoteFieldStore $fields,
        private FieldMetadataRefresher $fieldRefresher,
        private FieldMappingProvider $mappings,
        private CrmMetadataRefresher $crmRefresher,
        private CouponCampaignStore $couponCampaigns,
    ) {
    }

    #[Route(path: '/connections', name: 'api.action.mvx-active-campaign.flow.connections', defaults: ['_acl' => ['flow:read']], methods: ['GET'])]
    public function connections(): JsonResponse
    {
        $result = [];
        foreach ($this->db->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `activecampaign_connection` WHERE `active` = 1 ORDER BY `name`') as $id) {
            $connection = \is_string($id) ? $this->resolver->get($id, Context::createCLIContext()) : null;
            if ($connection !== null && ConnectionModuleGate::allows($connection, Module::FlowBuilder)) {
                $result[] = ['id' => $connection->getId(), 'name' => $connection->getName(), 'crm' => ConnectionModuleGate::allows($connection, Module::Crm)];
            }
        }

        return new JsonResponse(['connections' => $result]);
    }

    #[Route(path: '/{connectionId}/options', name: 'api.action.mvx-active-campaign.flow.options', defaults: ['_acl' => ['flow:read']], methods: ['GET'])]
    public function options(string $connectionId, Request $request): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        if (!$this->exists($connectionId)) {
            return self::error('Unknown connection id.', Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse($this->payload($connectionId, (string) $request->query->get('search', '')));
    }

    #[Route(path: '/{connectionId}/refresh', name: 'api.action.mvx-active-campaign.flow.refresh', defaults: ['_acl' => ['flow:update']], methods: ['POST'])]
    public function refresh(string $connectionId): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        if (!$this->exists($connectionId)) {
            return self::error('Unknown connection id.', Response::HTTP_NOT_FOUND);
        }

        try {
            $this->metadataRefresher->refreshConnection($connectionId);
            $this->fieldRefresher->refreshConnection($connectionId);
            $connection = $this->resolver->get($connectionId, Context::createCLIContext());
            if ($connection !== null && ConnectionModuleGate::allows($connection, Module::Crm)) {
                $this->crmRefresher->refreshConnection($connectionId);
            }
        } catch (ConnectionUnavailableException $e) {
            return self::error($e->getMessage(), Response::HTTP_CONFLICT, 'CONNECTION_UNAVAILABLE');
        } catch (ActiveCampaignApiException $e) {
            $titles = $e->getErrorTitles();

            return self::error($titles === [] ? $e->getMessage() : implode(' ', $titles), Response::HTTP_UNPROCESSABLE_ENTITY, 'ACTIVECAMPAIGN_ERROR');
        }

        return new JsonResponse($this->payload($connectionId, ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $connectionId, string $search): array
    {
        $mapped = [];
        foreach ($this->mappings->forConnection($connectionId, TargetObject::Contact, MappingDirection::Out) as $mapping) {
            $mapped[$mapping->targetField] = true;
        }
        $fields = array_map(static fn (string $field): array => ['value' => $field, 'label' => $field, 'type' => 'text', 'options' => [], 'mapped' => isset($mapped[$field])], FlowActionConfig::STANDARD_FIELDS);
        foreach ($this->fields->all($connectionId) as $field) {
            $fields[] = ['value' => 'field:' . $field->id, 'label' => $field->title, 'type' => $field->type?->value, 'options' => $field->toArray()['options'], 'mapped' => isset($mapped['field:' . $field->id])];
        }
        $items = fn (RemoteMetadataKind $kind): array => array_map(static fn (RemoteMetadataItem $item): array => $item->toArray(), $this->metadata->all($connectionId, $kind, $search));

        return [
            'lists' => $items(RemoteMetadataKind::List),
            'automations' => $items(RemoteMetadataKind::Automation),
            'fields' => $fields,
            // CRM actions (cached by Crm\Metadata\CrmMetadataRefresher)
            'pipelines' => $items(RemoteMetadataKind::Pipeline),
            'stages' => $items(RemoteMetadataKind::Stage),
            'users' => $items(RemoteMetadataKind::User),
            'taskTypes' => $items(RemoteMetadataKind::TaskType),
            // issue_coupon (coupons module)
            'couponCampaigns' => array_map(static fn (CouponCampaign $campaign): array => [
                'id' => $campaign->id,
                'key' => $campaign->key,
                'name' => $campaign->name,
                'active' => $campaign->active,
            ], $this->couponCampaigns->list($connectionId)),
            'refreshedAt' => $this->metadata->refreshedAt($connectionId, RemoteMetadataKind::List)?->format(\DATE_ATOM),
        ];
    }

    private function exists(string $connectionId): bool
    {
        return Uuid::isValid($connectionId) && $this->resolver->get($connectionId, Context::createCLIContext()) !== null;
    }

    private static function error(string $detail, int $status, string $code = 'INVALID_REQUEST'): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'detail' => $detail]]], $status);
    }
}
