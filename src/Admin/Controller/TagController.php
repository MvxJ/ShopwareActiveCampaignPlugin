<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Resource\Tag\Tag;
use Mvx\ActiveCampaign\Config\TagName;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Contact\Tag\Change\TagRuleChangeListener;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagResolver;
use Mvx\ActiveCampaign\Contact\Tag\Rule\RuleConditionInspector;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Indexer\Reindexer;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Tags of a connection: ActiveCampaign tags (list, create without duplicates), the condition check
 * of rules used by tag rules and the re-check prompt. Tag rules and tag options are written
 * through the DAL (activecampaign_tag_rule, activecampaign_connection).
 */
#[Route(path: '/api/_action/mvx-active-campaign/tags/{connectionId}', defaults: ['_routeScope' => ['api']])]
final readonly class TagController
{
    private const PAGE_SIZE = 25;

    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private TagResolver $tags,
        private RuleConditionInspector $inspector,
        private Reindexer $reindexer,
        private TagRuleChangeListener $changes,
    ) {
    }

    /**
     * Query: search, page (1-based). Tags carrying the connection's prefix are marked as managed.
     */
    #[Route(path: '', name: 'api.action.mvx-active-campaign.tags.list', defaults: ['_acl' => ['activecampaign_tag_rule:read']], methods: ['GET'])]
    public function list(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($request): JsonResponse {
            $page = max(1, $request->query->getInt('page', 1));
            $search = trim($request->query->getString('search'));
            $query = new ListQuery(self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE, extra: $search === '' ? [] : ['search' => $search]);
            $result = $this->clients->forConnection($connection->getId())->tags()->list($query);
            $prefix = TagPlan::key($connection->getTagPrefix());

            return new JsonResponse([
                'tags' => array_map(static fn (Tag $tag): array => [
                    'id' => $tag->id,
                    'name' => $tag->name,
                    'type' => $tag->type,
                    'managed' => $prefix !== '' && str_starts_with(TagPlan::key($tag->name), $prefix),
                ], $result->items),
                'total' => $result->total,
                'page' => $page,
                'limit' => self::PAGE_SIZE,
            ]);
        });
    }

    /**
     * Body: {name} (full name, prefix included). Returns the existing tag of that name or creates it.
     */
    #[Route(path: '', name: 'api.action.mvx-active-campaign.tags.create', defaults: ['_acl' => ['activecampaign_tag_rule:create']], methods: ['POST'])]
    public function create(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($request): JsonResponse {
            $name = $request->request->get('name');
            $error = TagName::error($name);
            if ($error !== null || !\is_string($name)) {
                return self::error($error ?? 'Invalid name.', Response::HTTP_BAD_REQUEST);
            }
            [$id, $created] = $this->tags->ensure($this->clients->forConnection($connection->getId())->tags(), $connection->getId(), $name);

            return new JsonResponse(['id' => $id, 'name' => $name, 'created' => $created], $created ? Response::HTTP_CREATED : Response::HTTP_OK);
        });
    }

    /**
     * Body: {ruleIds: [id]}. Per rule: conditions that cannot be evaluated without a cart and
     * whether the rule depends on the current time (re-checked daily).
     */
    #[Route(path: '/rule-check', name: 'api.action.mvx-active-campaign.tags.rule-check', defaults: ['_acl' => ['activecampaign_tag_rule:read']], methods: ['POST'])]
    public function ruleCheck(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function () use ($request): JsonResponse {
            $ruleIds = $request->request->all()['ruleIds'] ?? [];
            $ruleIds = array_values(array_filter(\is_array($ruleIds) ? $ruleIds : [], static fn (mixed $id): bool => \is_string($id) && Uuid::isValid($id)));

            $rules = [];
            foreach ($this->inspector->types(array_map(strtolower(...), $ruleIds)) as $ruleId => $types) {
                $rules[$ruleId] = [
                    'incompatible' => RuleConditionInspector::incompatible($types),
                    'timeBased' => RuleConditionInspector::isTimeBased($types),
                ];
            }

            return new JsonResponse(['rules' => (object) $rules]);
        });
    }

    /**
     * Body: {dismiss?: bool}. Without dismiss, re-checks the tags of all contacts (contact reindex;
     * only contacts whose tags or data changed are sent, on the bulk lane). Either way the prompt
     * is cleared.
     */
    #[Route(path: '/recheck', name: 'api.action.mvx-active-campaign.tags.recheck', defaults: ['_acl' => ['activecampaign_connection:update']], methods: ['POST'])]
    public function recheck(string $connectionId, Request $request): JsonResponse
    {
        return $this->withConnection($connectionId, function (ConnectionEntity $connection) use ($request): JsonResponse {
            $started = $request->request->getBoolean('dismiss')
                ? []
                : $this->reindexer->reindex(['contact'], [ActiveCampaignContactIndexer::OPTION_ECOM_CUSTOMER]);
            $this->changes->clear($connection->getId());

            return new JsonResponse(['started' => $started]);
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
