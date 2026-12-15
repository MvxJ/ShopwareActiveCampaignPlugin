<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Form\Embed\EmbedUrlBuilder;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteField;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Options of the CMS form elements in the administration: lists, automations and forms of the
 * ActiveCampaign account (cached for five minutes), the cached custom fields, the suggested embed
 * host and the submission counts of the connection.
 */
#[Route(path: '/api/_action/mvx-active-campaign/forms/{connectionId}', defaults: ['_routeScope' => ['api']])]
final readonly class FormController
{
    public const CACHE_SECONDS = 300;
    private const MAX_ITEMS = 500;

    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private RemoteFieldStore $remoteFields,
        private SubmissionStore $submissions,
        #[Autowire(service: 'cache.app')]
        private CacheInterface $cache,
        private CouponCampaignStore $couponCampaigns,
    ) {
    }

    #[Route(path: '/options', name: 'api.action.mvx-active-campaign.forms.options', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function options(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection): JsonResponse {
            $remote = $this->cache->get('mvx_ac_form_options_' . $connection->getId(), function (ItemInterface $item) use ($connection): array {
                $item->expiresAfter(self::CACHE_SECONDS);

                return $this->remoteOptions($this->clients->forConnection($connection->getId()));
            });

            return new JsonResponse($remote + [
                'fields' => array_values(array_map(static fn (RemoteField $field): array => $field->toArray(), $this->remoteFields->all($connection->getId()))),
                'embedHostSuggestion' => EmbedUrlBuilder::suggestHost($connection->getApiUrl()),
                'couponCampaigns' => array_map(static fn (CouponCampaign $campaign): array => [
                    'id' => $campaign->id,
                    'key' => $campaign->key,
                    'name' => $campaign->name,
                    'active' => $campaign->active,
                ], $this->couponCampaigns->list($connection->getId())),
            ]);
        });
    }

    #[Route(path: '/submissions', name: 'api.action.mvx-active-campaign.forms.submissions', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function submissions(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, fn (ConnectionEntity $connection): JsonResponse => new JsonResponse([
            'counts' => $this->submissions->countByStatus($connection->getId(), new \DateTimeImmutable('-30 days')),
        ]));
    }

    /**
     * @return array{lists: list<array{id: int, name: string}>, automations: list<array{id: int, name: string}>, forms: list<array{id: int, name: string}>}
     */
    private function remoteOptions(ActiveCampaignClient $client): array
    {
        $lists = [];
        foreach ($client->lists()->iterate(new ListQuery(100)) as $list) {
            $lists[] = ['id' => $list->id, 'name' => $list->name];
            if (\count($lists) >= self::MAX_ITEMS) {
                break;
            }
        }

        return [
            'lists' => $lists,
            'automations' => self::named($client->automations()->iterate(new ListQuery(100))),
            'forms' => self::named($client->forms()->iterate(new ListQuery(100))),
        ];
    }

    /**
     * @param iterable<array<mixed>> $items
     *
     * @return list<array{id: int, name: string}>
     */
    private static function named(iterable $items): array
    {
        $result = [];
        foreach ($items as $item) {
            $id = $item['id'] ?? null;
            $name = $item['name'] ?? null;
            if (is_numeric($id) && \is_string($name)) {
                $result[] = ['id' => (int) $id, 'name' => $name];
            }
            if (\count($result) >= self::MAX_ITEMS) {
                break;
            }
        }

        return $result;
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
