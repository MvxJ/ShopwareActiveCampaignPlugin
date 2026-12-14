<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Refresh;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagIdStoreInterface;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;
use Mvx\ActiveCampaign\Webhook\Inbound\RemoteContactStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Scheduled pull of the data that Rule Builder conditions reference (tags and lists of a
 * connection), as a complement to webhooks: tags and lists that the plugin itself writes never come
 * back as webhooks (the api source is not registered), and nothing seeds the state that existed
 * before the webhooks were registered.
 *
 *  - tags: members get the tag name; rows that have the tag but are no members lose it, unless a
 *    webhook arrived after the pull started (the newer webhook wins) or the member list was cut
 *    by the page budget.
 *  - lists: gap fill only. A member without a status for the list gets {active, source: pull};
 *    statuses from webhooks are never overwritten.
 *
 * Only contacts with a customer in the connection's sales channels are kept (one query per page).
 * A tag that does not exist in ActiveCampaign has no members; it is never created.
 *
 * @todo sandbox the filters tagid, listid and status of GET /contacts are documented but not verified
 */
final readonly class RuleDataPuller
{
    public const PAGE_SIZE = 100;
    public const MAX_PAGES = 100;
    public const SOURCE = 'pull';

    public function __construct(
        private ConditionReferenceCollector $references,
        private RemoteContactStore $store,
        private TagIdStoreInterface $tagIds,
        private Connection $connection,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function pull(ActiveCampaignClient $client, string $connectionId): void
    {
        $references = $this->references->collect($connectionId);
        if ($references['tags'] === [] && $references['lists'] === []) {
            return;
        }
        $channels = $this->connection->fetchFirstColumn(
            'SELECT `sales_channel_id` FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = ?',
            [Uuid::fromHexToBytes($connectionId)],
        );
        if ($channels === []) {
            return;
        }
        $start = $this->clock->now();
        $startText = RemoteContactStore::date($start);

        foreach ($references['tags'] as $name) {
            $tagId = $this->tagIds->find($connectionId, TagPlan::key($name));
            if ($tagId === null) {
                $tag = $client->tags()->findByName($name);
                if ($tag !== null) {
                    $this->tagIds->save($connectionId, $tag->id, $tag->name);
                    $tagId = $tag->id;
                }
            }
            [$members, $complete] = $tagId === null ? [[], true] : $this->members($client, ['tagid' => $tagId], $channels, $connectionId);
            $key = mb_strtolower($name);

            $this->store->merge($connectionId, $members, $start, static function (string $remoteId, array $state) use ($name, $key): array {
                $tags = $state['tags'] ?? [];
                foreach ($tags as $tag) {
                    if (mb_strtolower($tag) === $key) {
                        return $state;
                    }
                }
                $tags[] = $name;
                $state['tags'] = $tags;

                return $state;
            });
            if (!$complete) {
                continue;
            }
            $others = array_diff_key($this->store->contactsWithTags($connectionId), $members);
            $this->store->merge($connectionId, $others, $start, static function (string $remoteId, array $state) use ($key, $startText): array {
                if ($state['lastEventAt'] !== null && $state['lastEventAt'] >= $startText) {
                    return $state;
                }
                $state['tags'] = array_values(array_filter($state['tags'] ?? [], static fn (string $tag): bool => mb_strtolower($tag) !== $key));

                return $state;
            });
        }

        foreach ($references['lists'] as $listId) {
            [$members] = $this->members($client, ['listid' => $listId, 'status' => 1], $channels, $connectionId);
            $this->store->merge($connectionId, $members, $start, static function (string $remoteId, array $state) use ($listId, $startText): array {
                $state['listStatuses'][$listId] ??= ['status' => RemoteContactStore::STATUS_ACTIVE, 'at' => $startText, 'source' => self::SOURCE];

                return $state;
            });
        }
    }

    /**
     * @param array<string, scalar>    $filter
     * @param list<mixed>              $channels sales channel ids (bytes)
     *
     * @return array{array<array-key, array{email: ?string, customerId: ?string}>, bool} local members keyed by remote id, whether every page was read
     */
    private function members(ActiveCampaignClient $client, array $filter, array $channels, string $connectionId): array
    {
        $members = [];
        $query = new ListQuery(self::PAGE_SIZE, extra: $filter);
        for ($page = 0; $page < self::MAX_PAGES; ++$page) {
            $result = $client->contacts()->list($query);
            $emails = [];
            foreach ($result->items as $contact) {
                if ($contact->email !== '') {
                    $emails[mb_strtolower($contact->email)] = (string) $contact->id;
                }
            }
            if ($emails !== []) {
                $customers = [];
                foreach ($this->connection->fetchAllAssociative(
                    'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(`email`) AS `email` FROM `customer`
                     WHERE `email` IN (:emails) AND `sales_channel_id` IN (:channels) ORDER BY `guest`, `created_at`',
                    ['emails' => array_map('strval', array_keys($emails)), 'channels' => $channels],
                    ['emails' => ArrayParameterType::STRING, 'channels' => ArrayParameterType::BINARY],
                ) as $row) {
                    if (\is_string($row['email']) && \is_string($row['id'])) {
                        $customers[$row['email']] ??= $row['id'];
                    }
                }
                foreach ($customers as $email => $customerId) {
                    $members[$emails[$email]] = ['email' => $email, 'customerId' => $customerId];
                }
            }
            if (!$result->hasMore()) {
                return [$members, true];
            }
            $query = $query->withOffset($query->offset + \count($result->items));
        }

        $this->logger->warning('ActiveCampaign rule data pull stopped at the page budget; memberships are only added', [
            'connectionId' => $connectionId,
            'filter' => $filter,
            'pages' => self::MAX_PAGES,
        ]);

        return [$members, false];
    }
}
