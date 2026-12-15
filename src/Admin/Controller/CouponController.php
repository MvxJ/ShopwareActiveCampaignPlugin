<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStore;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignInput;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignKey;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\CouponModule;
use Mvx\ActiveCampaign\Coupon\Pool\PoolRefiller;
use Mvx\ActiveCampaign\Coupon\Pool\PromotionInspector;
use Mvx\ActiveCampaign\Coupon\Webhook\CouponUrl;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldRequest;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteField;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldCreator;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Mvx\ActiveCampaign\Webhook\Security\WebhookTokenStore;
use Mvx\ActiveCampaign\Webhook\Setup\WebhookUrlBuilder;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Coupon campaigns of a connection: list with pool statistics, create, change, delete, refill now,
 * the ActiveCampaign field (create SW_COUPON_<KEY> or pick a text field), the promotions with
 * individual codes and the URL for the webhook action of automations (full URL for editors only:
 * it contains the connection's webhook token).
 */
#[Route(path: '/api/_action/mvx-active-campaign/coupons/{connectionId}', defaults: ['_routeScope' => ['api']])]
final readonly class CouponController
{
    public function __construct(
        private ConnectionResolver $resolver,
        private CouponCampaignStore $campaigns,
        private AssignmentStore $assignments,
        private PromotionInspector $promotions,
        private PoolRefiller $refiller,
        private CouponModule $module,
        private RemoteFieldCreator $fieldCreator,
        private RemoteFieldStore $fields,
        private WebhookTokenStore $tokens,
        private WebhookUrlBuilder $urls,
        private Connection $connection,
        private ClockInterface $clock,
    ) {
    }

    #[Route(path: '', name: 'api.action.mvx-active-campaign.coupons.list', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'])]
    public function list(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, fn (ConnectionEntity $connection): JsonResponse => new JsonResponse([
            'moduleOn' => $this->module->isOn($connection),
            'baseUrlWarning' => WebhookUrlBuilder::warning($this->urls->baseUrl()),
            'campaigns' => array_map(fn (CouponCampaign $campaign): array => $this->describe($campaign), $this->campaigns->list($connection->getId())),
        ]));
    }

    #[Route(path: '', name: 'api.action.mvx-active-campaign.coupons.create', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function create(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, fn (ConnectionEntity $connection): JsonResponse => $this->save($connection, null, $request->request->all()));
    }

    #[Route(path: '/{campaignId}', name: 'api.action.mvx-active-campaign.coupons.update', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['PATCH'])]
    public function update(string $connectionId, string $campaignId, Request $request): JsonResponse
    {
        return $this->withCampaign($connectionId, $campaignId, fn (ConnectionEntity $connection, CouponCampaign $campaign): JsonResponse => $this->save($connection, $campaign, $request->request->all()));
    }

    #[Route(path: '/{campaignId}', name: 'api.action.mvx-active-campaign.coupons.delete', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['DELETE'])]
    public function delete(string $connectionId, string $campaignId): JsonResponse
    {
        return $this->withCampaign($connectionId, $campaignId, function (ConnectionEntity $connection, CouponCampaign $campaign): JsonResponse {
            $this->campaigns->delete($campaign->id);

            return new JsonResponse(['deleted' => $campaign->id]);
        });
    }

    #[Route(path: '/{campaignId}/refill', name: 'api.action.mvx-active-campaign.coupons.refill', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function refill(string $connectionId, string $campaignId): JsonResponse
    {
        return $this->withCampaign($connectionId, $campaignId, function (ConnectionEntity $connection, CouponCampaign $campaign): JsonResponse {
            $result = $this->refiller->refill($campaign, $this->clock->now(), $campaign->refillBatch);

            return new JsonResponse(['result' => $result->toArray(), 'campaign' => $this->describe($this->campaigns->find($campaign->id) ?? $campaign)]);
        });
    }

    /**
     * Creates the text field SW_COUPON_<KEY> in ActiveCampaign (or reuses a field with that tag)
     * and assigns it to the campaign.
     */
    #[Route(path: '/{campaignId}/field', name: 'api.action.mvx-active-campaign.coupons.field', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function createField(string $connectionId, string $campaignId): JsonResponse
    {
        return $this->withCampaign($connectionId, $campaignId, function (ConnectionEntity $connection, CouponCampaign $campaign): JsonResponse {
            $perstag = CampaignKey::fieldPerstag($campaign->key);
            ['field' => $field, 'created' => $created] = $this->fieldCreator->create(
                $connection->getId(),
                new FieldRequest('Shopware coupon ' . $campaign->name, FieldType::Text, $perstag),
            );
            ['input' => $input] = CampaignInput::fromArray(['fieldId' => $field->id, 'fieldPerstag' => $field->perstag], $campaign);
            if ($input !== null) {
                $this->campaigns->save($connection->getId(), $input, $campaign->id, $this->clock->now());
            }

            return new JsonResponse(['field' => $field->toArray(), 'created' => $created, 'campaign' => $this->describe($this->campaigns->find($campaign->id) ?? $campaign)]);
        });
    }

    /**
     * Full URL for the webhook action of an automation (contains the webhook token).
     */
    #[Route(path: '/{campaignId}/url', name: 'api.action.mvx-active-campaign.coupons.url', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['GET'])]
    public function url(string $connectionId, string $campaignId): JsonResponse
    {
        return $this->withCampaign($connectionId, $campaignId, function (ConnectionEntity $connection, CouponCampaign $campaign): JsonResponse {
            $base = $this->urls->baseUrl();
            if ($base === null) {
                return self::error('Set the webhook base URL or APP_URL first.', Response::HTTP_CONFLICT, 'BASE_URL_MISSING');
            }

            return new JsonResponse(['url' => CouponUrl::build($base, $connection->getId(), $this->tokens->ensure($connection->getId()), $campaign->key)]);
        });
    }

    /**
     * Options of the edit modal: promotions with individual codes and the text fields of the connection.
     */
    #[Route(path: '/options', name: 'api.action.mvx-active-campaign.coupons.options', defaults: ['_acl' => ['activecampaign_connection:read']], methods: ['GET'], priority: 10)]
    public function options(string $connectionId): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection): JsonResponse {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(p.`id`)) AS `id`, p.`active`, p.`individual_code_pattern`,
                        (SELECT t.`name` FROM `promotion_translation` t WHERE t.`promotion_id` = p.`id` AND t.`name` IS NOT NULL LIMIT 1) AS `name`
                 FROM `promotion` p WHERE p.`use_codes` = 1 AND p.`use_individual_codes` = 1 ORDER BY `name` LIMIT 500',
            );

            return new JsonResponse([
                'promotions' => array_map(static fn (array $row): array => [
                    'id' => $row['id'],
                    'name' => $row['name'] ?? $row['id'],
                    'active' => (bool) $row['active'],
                    'pattern' => $row['individual_code_pattern'],
                ], $rows),
                'fields' => array_values(array_map(
                    static fn (RemoteField $field): array => ['id' => $field->id, 'title' => $field->title, 'perstag' => $field->perstag],
                    array_filter($this->fields->all($connection->getId()), static fn (RemoteField $field): bool => \in_array($field->type, [FieldType::Text, FieldType::Textarea], true)),
                )),
            ]);
        });
    }

    /**
     * @param array<mixed> $data
     */
    private function save(ConnectionEntity $connection, ?CouponCampaign $campaign, array $data): JsonResponse
    {
        if (isset($data['fieldId']) && is_numeric($data['fieldId']) && !isset($data['fieldPerstag'])) {
            $data['fieldPerstag'] = $this->fields->find($connection->getId(), (int) $data['fieldId'])?->perstag;
        }
        ['input' => $input, 'errors' => $errors] = CampaignInput::fromArray($data, $campaign);
        if ($input === null) {
            return new JsonResponse(['errors' => array_map(
                static fn (string $field, string $detail): array => ['code' => 'INVALID_COUPON_CAMPAIGN', 'detail' => $field . ': ' . $detail, 'source' => ['pointer' => '/' . $field]],
                array_keys($errors),
                array_values($errors),
            )], Response::HTTP_BAD_REQUEST);
        }
        try {
            $id = $this->campaigns->save($connection->getId(), $input, $campaign?->id, $this->clock->now());
        } catch (UniqueConstraintViolationException) {
            return self::error('key: a campaign with this key exists.', Response::HTTP_BAD_REQUEST, 'DUPLICATE_KEY');
        }
        $saved = $this->campaigns->find($id);
        if ($saved !== null && $saved->promotionId !== null) {
            // first check (and a first batch of codes) right away, so the status is current
            $this->refiller->refill($saved, $this->clock->now());
            $saved = $this->campaigns->find($id) ?? $saved;
        }

        return new JsonResponse(['campaign' => $saved === null ? null : $this->describe($saved)], $campaign === null ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(CouponCampaign $campaign): array
    {
        $promotion = $this->promotions->inspect($campaign->promotionId);
        $base = $this->urls->baseUrl();

        return $campaign->toArray() + [
            'promotionName' => $promotion->name,
            'promotionProblem' => $promotion->problem($this->clock->now()),
            'perstag' => $campaign->fieldPerstag === null ? null : '%' . $campaign->fieldPerstag . '%',
            'suggestedPerstag' => CampaignKey::fieldPerstag($campaign->key),
            'maskedUrl' => $base === null ? null : CouponUrl::build($base, $campaign->connectionId, '***', $campaign->key),
            'stats' => [
                'total' => $campaign->promotionId === null ? 0 : $this->assignments->totalCodes($campaign->promotionId),
                'free' => $campaign->promotionId === null ? 0 : $this->assignments->freeCodes($campaign->promotionId),
                'assigned' => $this->assignments->countByStatus($campaign->id),
            ],
        ];
    }

    /**
     * @param callable(ConnectionEntity, CouponCampaign): JsonResponse $action
     */
    private function withCampaign(string $connectionId, string $campaignId, callable $action): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($campaignId, $action): JsonResponse {
            $campaign = $this->campaigns->find(strtolower($campaignId));
            if ($campaign === null || $campaign->connectionId !== $connection->getId()) {
                return self::error('Unknown coupon campaign.', Response::HTTP_NOT_FOUND);
            }

            return $action($connection, $campaign);
        });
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
