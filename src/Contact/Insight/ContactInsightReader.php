<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Insight;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsent;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentStore;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagIdStoreInterface;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataKind;
use Mvx\ActiveCampaign\Sync\Metadata\Remote\RemoteMetadataStore;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Cache\CacheItemPoolInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * ActiveCampaign data of one customer for the administration (customer detail tab): the stored sync
 * states and the live contact data (tags, lists, automations, scores, recent activities). Live data
 * is cached for CACHE_SECONDS per connection and customer; API errors return the stored data with
 * an error code instead of failing.
 *
 * @todo sandbox the shapes of contacts/{id}/contactLists, scoreValues and activities
 */
final readonly class ContactInsightReader
{
    public const CACHE_SECONDS = 60;
    public const ACTIVITY_LIMIT = 10;

    public function __construct(
        private Connection $connection,
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private SyncStateStore $states,
        private RemoteMetadataStore $metadata,
        private Redactor $redactor,
        private TagIdStoreInterface $tagIds,
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
        private ?ChannelConsentStore $channelConsents = null,
    ) {
    }

    /**
     * @return array<string, mixed>|null null for an unknown customer
     */
    public function read(string $customerId, Context $context): ?array
    {
        $customer = $this->connection->fetchAssociative(
            'SELECT `email`, LOWER(HEX(`sales_channel_id`)) AS `sales_channel_id` FROM `customer` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($customerId)],
        );
        if ($customer === false) {
            return null;
        }

        $states = array_map(self::state(...), $this->states->findForEntities(SyncEntity::Customer, [$customerId]));
        $channelConsents = array_values(array_map(
            static fn (ChannelConsent $consent): array => $consent->toArray(),
            $this->channelConsents?->forAddress(self::toString($customer['sales_channel_id']), self::toString($customer['email'])) ?? [],
        ));
        $connection = $this->resolver->forSalesChannel(self::toString($customer['sales_channel_id']), $context);
        if ($connection === null) {
            return ['connection' => null, 'states' => $states, 'channelConsents' => $channelConsents, 'contact' => null, 'error' => 'no_connection'];
        }

        $result = ['connection' => ['id' => $connection->getId(), 'name' => $connection->getName(), 'status' => $connection->getStatus()->value], 'states' => $states, 'channelConsents' => $channelConsents];
        $item = $this->cache->getItem(self::cacheKey($connection->getId(), $customerId));
        $cached = $item->isHit() ? $item->get() : null;
        if (\is_array($cached)) {
            /** @var array<string, mixed> $cached */
            return $result + $cached + ['cached' => true];
        }

        $live = $this->live($connection, $customerId, self::toString($customer['email']));
        if ($live['error'] === null) {
            $item->set($live)->expiresAfter(self::CACHE_SECONDS);
            $this->cache->save($item);
        }

        return $result + $live + ['cached' => false];
    }

    public function forget(string $connectionId, string $customerId): void
    {
        $this->cache->deleteItem(self::cacheKey($connectionId, $customerId));
    }

    /**
     * @return array<string, mixed>
     */
    private function live(ConnectionEntity $connection, string $customerId, string $email): array
    {
        $contactState = $this->states->find(new SyncStateKey(SyncEntity::Customer, $customerId, $connection->getId(), RemoteType::Contact));

        try {
            $client = $this->clients->forConnection($connection->getId());
            $contactId = $contactState?->remoteId !== null && ctype_digit($contactState->remoteId) ? (int) $contactState->remoteId : null;
            $contact = $contactId !== null ? $client->contacts()->get($contactId) : $client->contacts()->findByEmail($email);
            if ($contact === null) {
                return ['contact' => null, 'error' => null];
            }

            $tags = $this->tagNames($client, $connection->getId(), array_values(array_unique($client->contacts()->tagsOf($contact->id))));

            $lists = [];
            foreach ($client->rest()->get('contacts/' . $contact->id . '/contactLists')->json()->objects('contactLists') as $contactList) {
                $listId = $contactList->string('list');
                $lists[] = [
                    'id' => $listId,
                    'name' => $this->metadata->find($connection->getId(), RemoteMetadataKind::List, $listId)?->name,
                    'status' => match ($contactList->string('status')) {
                        '1' => 'active',
                        '2' => 'unsubscribed',
                        '3' => 'bounced',
                        default => 'unconfirmed',
                    },
                ];
            }

            $automations = array_map(fn (array $entry): array => $entry + [
                'name' => $this->metadata->find($connection->getId(), RemoteMetadataKind::Automation, (string) $entry['automation'])?->name,
            ], $client->contactAutomations()->ofContact($contact->id));

            $scores = [];
            foreach ($client->rest()->get('contacts/' . $contact->id . '/scoreValues')->json()->objects('scoreValues') as $scoreValue) {
                $scores[] = [
                    'score' => $scoreValue->string('score'),
                    'name' => $this->metadata->find($connection->getId(), RemoteMetadataKind::Score, $scoreValue->string('score'))?->name,
                    'value' => $scoreValue->nullableString('scoreValue'),
                ];
            }

            $activities = [];
            foreach ($client->rest()->get('activities', ['contact' => $contact->id, 'limit' => self::ACTIVITY_LIMIT, 'orders[tstamp]' => 'DESC'])->json()->objects('activities') as $activity) {
                $activities[] = [
                    'type' => $activity->string('reference_type'),
                    'action' => $activity->string('reference_action'),
                    'at' => $activity->nullableString('tstamp'),
                ];
            }

            return [
                'contact' => [
                    'id' => (string) $contact->id,
                    'email' => $contact->email,
                    'firstName' => $contact->firstName,
                    'lastName' => $contact->lastName,
                    'url' => self::contactUrl($connection->getApiUrl(), $contact->id),
                ],
                'tags' => array_values($tags),
                'lists' => $lists,
                'automations' => $automations,
                'scores' => $scores,
                'activities' => \array_slice($activities, 0, self::ACTIVITY_LIMIT),
                'error' => null,
            ];
        } catch (ActiveCampaignApiException $error) {
            return ['contact' => null, 'error' => self::errorCode($error), 'errorMessage' => $this->redactor->redactString($error->getMessage())];
        } catch (ConnectionUnavailableException $error) {
            return ['contact' => null, 'error' => 'connection_unavailable', 'errorMessage' => $this->redactor->redactString($error->getMessage())];
        }
    }

    /**
     * Names from the local tag cache; unknown tags are fetched once and cached.
     *
     * @param list<int> $tagIds
     *
     * @return list<string>
     */
    private function tagNames(ActiveCampaignClient $client, string $connectionId, array $tagIds): array
    {
        if ($tagIds === []) {
            return [];
        }
        $names = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `tag_id`, `name` FROM `activecampaign_remote_tag` WHERE `connection_id` = :id AND `tag_id` IN (:tagIds)',
            ['id' => Uuid::fromHexToBytes($connectionId), 'tagIds' => $tagIds],
            ['tagIds' => ArrayParameterType::INTEGER],
        ) as $row) {
            if (is_numeric($row['tag_id']) && \is_string($row['name'])) {
                $names[(int) $row['tag_id']] = $row['name'];
            }
        }
        foreach ($tagIds as $tagId) {
            if (!isset($names[$tagId])) {
                try {
                    $tag = $client->tags()->get($tagId);
                } catch (NotFoundException) {
                    continue;
                }
                $this->tagIds->save($connectionId, $tag->id, $tag->name);
                $names[$tagId] = $tag->name;
            }
        }
        sort($names);

        return array_values(array_unique($names));
    }

    /**
     * Contact page in the ActiveCampaign application: https://<account>.activehosted.com/app/contacts/<id>.
     * The account is the first label of the API host (https://<account>.api-us1.com).
     */
    public static function contactUrl(string $apiUrl, int|string $contactId): ?string
    {
        $host = parse_url($apiUrl, \PHP_URL_HOST);
        if (!\is_string($host) || !str_contains($host, '.')) {
            return null;
        }
        $account = explode('.', $host)[0];

        return preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/i', $account) === 1 ? 'https://' . strtolower($account) . '.activehosted.com/app/contacts/' . $contactId : null;
    }

    private static function errorCode(ActiveCampaignApiException $error): string
    {
        $status = $error->getStatusCode();

        return $status === null || $status === 0 ? 'transport' : 'http_' . $status;
    }

    private static function cacheKey(string $connectionId, string $customerId): string
    {
        return 'mvx_ac_insight_' . $connectionId . '_' . $customerId;
    }

    /**
     * @return array<string, mixed>
     */
    public static function state(SyncStateRecord $record): array
    {
        return [
            'id' => $record->id,
            'connectionId' => $record->connectionId,
            'remoteType' => $record->remoteType->value,
            'remoteId' => $record->remoteId,
            'remoteRefs' => $record->remoteRefs,
            'status' => $record->status->value,
            'attempts' => $record->attempts,
            'lastErrorCode' => $record->lastErrorCode,
            'lastError' => $record->lastError,
            'nextAttemptAt' => $record->nextAttemptAt?->format(\DATE_ATOM),
            'syncedAt' => $record->syncedAt?->format(\DATE_ATOM),
        ];
    }

    private static function toString(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
