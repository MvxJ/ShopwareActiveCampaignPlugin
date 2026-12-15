<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Mvx\ActiveCampaign\ProductAlert\Delivery\AlertField;
use Mvx\ActiveCampaign\ProductAlert\Delivery\AlertFieldProvider;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertModule;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettings;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettingsProvider;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataItem;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataKind;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataStore;
use Mvx\ActiveCampaign\Tracking\Event\EventTracker;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Product alerts of a connection: settings (types, threshold, wishlists, double opt-in, consent,
 * notification list, timings), the SW_ALERT_* fields ("create fields"), the alert list with filters,
 * the most wanted products and cancelling an alert.
 */
#[Route(path: '/api/_action/mvx-active-campaign/product-alerts/{connectionId}', defaults: ['_routeScope' => ['api']])]
final readonly class ProductAlertController
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ProductAlertModule $module,
        private AlertSettingsProvider $settings,
        private ProductAlertStore $alerts,
        private AlertFieldProvider $fieldProvider,
        private RemoteFieldStore $fields,
        private RemoteMetadataStore $metadata,
        private ClockInterface $clock,
    ) {
    }

    #[Route(path: '', name: 'api.action.mvx-active-campaign.product-alerts.status', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function status(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, fn (ConnectionEntity $connection): JsonResponse => new JsonResponse($this->payload($connection)));
    }

    #[Route(path: '/settings', name: 'api.action.mvx-active-campaign.product-alerts.settings', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['PUT'])]
    public function saveSettings(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($request): JsonResponse {
            ['settings' => $settings, 'errors' => $errors] = AlertSettings::fromArray($request->request->all());
            if ($errors !== []) {
                return self::error(implode(' ', $errors), Response::HTTP_BAD_REQUEST);
            }
            $this->settings->save($connection->getId(), $settings);

            return new JsonResponse($this->payload($connection));
        });
    }

    #[Route(path: '/fields', name: 'api.action.mvx-active-campaign.product-alerts.fields', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function createFields(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection): JsonResponse {
            try {
                $this->fieldProvider->ensure($connection->getId());
            } catch (ConnectionUnavailableException $e) {
                return self::error($e->getMessage(), Response::HTTP_CONFLICT, 'CONNECTION_UNAVAILABLE');
            } catch (ActiveCampaignApiException $e) {
                $titles = $e->getErrorTitles();

                return self::error($titles === [] ? $e->getMessage() : implode(' ', $titles), Response::HTTP_UNPROCESSABLE_ENTITY, 'ACTIVECAMPAIGN_ERROR');
            }

            return new JsonResponse($this->payload($connection));
        });
    }

    #[Route(path: '/alerts', name: 'api.action.mvx-active-campaign.product-alerts.list', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function list(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($request): JsonResponse {
            $limit = max(1, min(100, $request->query->getInt('limit', 25)));
            $page = max(1, $request->query->getInt('page', 1));
            $filter = [];
            foreach (['type', 'status', 'productId', 'salesChannelId'] as $key) {
                $value = $request->query->get($key);
                $filter[$key] = \is_string($value) && $value !== '' ? $value : null;
            }

            return new JsonResponse($this->alerts->search($connection->getId(), $filter, $limit, ($page - 1) * $limit) + ['page' => $page, 'limit' => $limit]);
        });
    }

    #[Route(path: '/alerts/{alertId}/cancel', name: 'api.action.mvx-active-campaign.product-alerts.cancel', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function cancel(string $connectionId, string $alertId): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($alertId): JsonResponse {
            $alert = $this->alerts->find(strtolower($alertId));
            if ($alert === null || $alert->connectionId !== $connection->getId()) {
                return self::error('Unknown alert id.', Response::HTTP_NOT_FOUND);
            }

            return new JsonResponse(['cancelled' => $this->alerts->cancel($alert->id, $this->clock->now())]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ConnectionEntity $connection): array
    {
        $fields = [];
        foreach (AlertField::cases() as $field) {
            $fields[] = ['perstag' => $field->value, 'id' => $this->fields->findByPerstag($connection->getId(), $field->value)?->id];
        }

        return [
            'moduleOn' => $this->module->isOn($connection),
            'eventTracking' => EventTracker::isConfigured($connection),
            'settings' => $this->settings->forConnection($connection->getId())->toArray(),
            'fields' => $fields,
            'lists' => array_map(static fn (RemoteMetadataItem $item): array => $item->toArray(), $this->metadata->all($connection->getId(), RemoteMetadataKind::List)),
            'topProducts' => $this->alerts->topProducts($connection->getId()),
        ];
    }

    /**
     * @param callable(ConnectionEntity): JsonResponse $action
     */
    private function withConnection(string $connectionId, callable $action): JsonResponse
    {
        $connectionId = strtolower($connectionId);
        $connection = Uuid::isValid($connectionId) ? $this->resolver->get($connectionId, Context::createCLIContext()) : null;

        return $connection === null ? self::error('Unknown connection id.', Response::HTTP_NOT_FOUND) : $action($connection);
    }

    private static function error(string $detail, int $status, string $code = 'INVALID_REQUEST'): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'detail' => $detail]]], $status);
    }
}
