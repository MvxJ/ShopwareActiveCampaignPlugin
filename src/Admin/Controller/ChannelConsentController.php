<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentFieldProvider;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentSettings;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentSettingsProvider;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ConsentChannel;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataItem;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataKind;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataStore;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * SMS/WhatsApp consents of a connection: settings (channels, capture points, tags, SMS list,
 * default country, texts) and the SW_*_CONSENT fields. Switching the feature on creates the fields;
 * it is refused while the connection does not send phone numbers (data minimisation).
 */
#[Route(path: '/api/_action/mvx-active-campaign/channel-consents/{connectionId}', defaults: ['_routeScope' => ['api']])]
final readonly class ChannelConsentController
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ChannelConsentSettingsProvider $settings,
        private ChannelConsentFieldProvider $fieldProvider,
        private RemoteFieldStore $fields,
        private RemoteMetadataStore $metadata,
    ) {
    }

    #[Route(path: '', name: 'api.action.mvx-active-campaign.channel-consents.status', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function status(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, fn (ConnectionEntity $connection): JsonResponse => new JsonResponse($this->payload($connection)));
    }

    #[Route(path: '/settings', name: 'api.action.mvx-active-campaign.channel-consents.settings', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['PUT'])]
    public function saveSettings(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($request): JsonResponse {
            ['settings' => $settings, 'errors' => $errors] = ChannelConsentSettings::fromArray($request->request->all());
            if ($errors !== []) {
                return self::error(implode(' ', $errors), Response::HTTP_BAD_REQUEST);
            }
            if ($settings->enabled && !$this->settings->phoneAllowed($connection->getId())) {
                return self::error('The connection does not send phone numbers (data minimisation). Switch "phone" on first.', Response::HTTP_BAD_REQUEST, 'PHONE_NOT_SENT');
            }
            $this->settings->save($connection->getId(), $settings);
            if ($settings->enabled) {
                $error = $this->ensureFields($connection->getId(), $settings->channels);
                if ($error !== null) {
                    return $error;
                }
            }

            return new JsonResponse($this->payload($connection));
        });
    }

    #[Route(path: '/fields', name: 'api.action.mvx-active-campaign.channel-consents.fields', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function createFields(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection): JsonResponse {
            return $this->ensureFields($connection->getId(), $this->settings->forConnection($connection->getId())->channels) ?? new JsonResponse($this->payload($connection));
        });
    }

    /**
     * @param list<ConsentChannel> $channels
     */
    private function ensureFields(string $connectionId, array $channels): ?JsonResponse
    {
        try {
            $this->fieldProvider->ensure($connectionId, $channels);
        } catch (ConnectionUnavailableException $e) {
            return self::error($e->getMessage(), Response::HTTP_CONFLICT, 'CONNECTION_UNAVAILABLE');
        } catch (ActiveCampaignApiException $e) {
            $titles = $e->getErrorTitles();

            return self::error($titles === [] ? $e->getMessage() : implode(' ', $titles), Response::HTTP_UNPROCESSABLE_ENTITY, 'ACTIVECAMPAIGN_ERROR');
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ConnectionEntity $connection): array
    {
        $fields = [];
        foreach (ConsentChannel::perstags() as $perstag) {
            $fields[] = ['perstag' => $perstag, 'id' => $this->fields->findByPerstag($connection->getId(), $perstag)?->id];
        }

        return [
            'settings' => $this->settings->forConnection($connection->getId())->toArray(),
            'phoneAllowed' => $this->settings->phoneAllowed($connection->getId()),
            'active' => $this->settings->active($connection->getId()) !== null,
            'fields' => $fields,
            'lists' => array_map(static fn (RemoteMetadataItem $item): array => $item->toArray(), $this->metadata->all($connection->getId(), RemoteMetadataKind::List)),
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
