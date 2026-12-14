<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Api\ConnectionTest\AccountFeature;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\CustomObject\Schema\CustomObjectSchemaSync;
use Mvx\ActiveCampaign\CustomObject\Schema\SchemaProvisioner;
use Mvx\ActiveCampaign\CustomObject\Schema\SchemaStateStore;
use Mvx\ActiveCampaign\CustomObject\Settings\CustomObjectSettingsProvider;
use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeRegistry;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Custom objects tab of the connection detail: plan availability, the types with their switch and
 * schema state, and "Create or update schemas" (synchronous; a schema that became ready starts the
 * back-fill of the type's records).
 */
#[Route(path: '/api/_action/mvx-active-campaign/connection/{connectionId}/custom-objects', defaults: ['_routeScope' => ['api']])]
final readonly class CustomObjectController
{
    public function __construct(
        private ConnectionResolver $resolver,
        private CustomObjectTypeRegistry $types,
        private CustomObjectSettingsProvider $settings,
        private SchemaStateStore $states,
        private CustomObjectSchemaSync $sync,
        private SchemaProvisioner $provisioner,
    ) {
    }

    #[Route(path: '', name: 'api.action.mvx-active-campaign.custom-objects.status', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function status(string $connectionId): JsonResponse
    {
        $connection = $this->connection($connectionId);
        if ($connection === null) {
            return self::error('Unknown connection id.', Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse($this->payload($connection));
    }

    #[Route(path: '/provision', name: 'api.action.mvx-active-campaign.custom-objects.provision', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function provision(string $connectionId): JsonResponse
    {
        $connection = $this->connection($connectionId);
        if ($connection === null) {
            return self::error('Unknown connection id.', Response::HTTP_NOT_FOUND);
        }
        $changed = false;
        foreach ($this->sync->enabledTypes($connection) as $type) {
            try {
                $changed = $this->sync->provision($connection->getId(), $type) || $changed;
            } catch (ConnectionUnavailableException $e) {
                return self::error($e->getMessage(), Response::HTTP_CONFLICT, 'CONNECTION_UNAVAILABLE');
            } catch (ActiveCampaignApiException $e) {
                $titles = $e->getErrorTitles();
                $this->provisioner->markFailed($connection->getId(), $type, $titles === [] ? $e->getMessage() : implode(' ', $titles));
            }
        }
        if ($changed) {
            $this->sync->backfill();
        }
        $this->resolver->reset();
        $connection = $this->connection($connectionId);

        return $connection === null ? self::error('Unknown connection id.', Response::HTTP_NOT_FOUND) : new JsonResponse($this->payload($connection));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ConnectionEntity $connection): array
    {
        $settings = $this->settings->forConnection($connection->getId());
        $states = $this->states->all($connection->getId());
        $types = [];
        foreach ($this->types->all() as $key => $type) {
            $types[] = [
                'key' => $key,
                'slug' => $type->schema()->slug,
                'version' => $type->version(),
                'enabled' => $settings->isEnabled($key),
                'schema' => ($states[$key] ?? null)?->toArray(),
            ];
        }

        return [
            'availability' => $connection->feature(AccountFeature::CustomObjects)->value,
            'moduleOn' => $connection->isModuleToggled(Module::CustomObjects),
            'types' => $types,
        ];
    }

    private function connection(string $connectionId): ?ConnectionEntity
    {
        $connectionId = strtolower($connectionId);

        return Uuid::isValid($connectionId) ? $this->resolver->get($connectionId, Context::createCLIContext()) : null;
    }

    private static function error(string $detail, int $status, string $code = 'INVALID_REQUEST'): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'detail' => $detail]]], $status);
    }
}
