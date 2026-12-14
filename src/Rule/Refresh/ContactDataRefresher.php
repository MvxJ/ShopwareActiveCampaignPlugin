<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Refresh;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagIdStoreInterface;
use Mvx\ActiveCampaign\Rule\Data\RemoteContactDataLoader;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Webhook\Inbound\RemoteContactStore;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;

/**
 * Login refresh of one customer's contact: tags (replaced), list statuses (gap fill, webhook
 * statuses win) and score values (replaced; the only source of scores). Three requests, at most
 * once per DEBOUNCE_SECONDS per contact (refreshed_at of the row).
 *
 * @todo sandbox GET contacts/{id}/contactLists and contacts/{id}/scoreValues response shapes
 */
final readonly class ContactDataRefresher
{
    public const DEBOUNCE_SECONDS = 6 * 3600;

    public function __construct(
        private Connection $connection,
        private RemoteContactDataLoader $loader,
        private RemoteContactStore $store,
        private SyncStateStore $states,
        private TagIdStoreInterface $tagIds,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Whether the customer's data was refreshed recently enough (no request needed).
     */
    public function isFresh(string $connectionId, string $customerId): bool
    {
        $email = $this->email($customerId);
        if ($email === null) {
            return true;
        }
        $refreshedAt = $this->loader->load($connectionId, $customerId, $email)->getRefreshedAt();

        return $refreshedAt !== null && $refreshedAt->getTimestamp() > $this->clock->now()->getTimestamp() - self::DEBOUNCE_SECONDS;
    }

    public function refresh(ActiveCampaignClient $client, string $connectionId, string $customerId): void
    {
        $email = $this->email($customerId);
        if ($email === null) {
            return;
        }
        $remoteId = $this->loader->remoteId($connectionId, $customerId, $email)
            ?? $this->states->find(new SyncStateKey(SyncEntity::Customer, $customerId, $connectionId, RemoteType::Contact))->remoteId
            ?? (($contact = $client->contacts()->findByEmail($email)) === null ? null : (string) $contact->id);
        if ($remoteId === null || !ctype_digit($remoteId)) {
            return;
        }
        $contactId = (int) $remoteId;
        $now = $this->clock->now();

        $tags = $this->tagNames($client, $connectionId, array_values($client->contacts()->tagsOf($contactId)));
        $lists = [];
        foreach ($client->rest()->get('contacts/' . $contactId . '/contactLists')->json()->objects('contactLists') as $contactList) {
            $status = match ($contactList->string('status')) {
                '1' => RemoteContactStore::STATUS_ACTIVE,
                '2' => RemoteContactStore::STATUS_UNSUBSCRIBED,
                default => null,
            };
            if ($status !== null && $contactList->string('list') !== '') {
                $lists[$contactList->string('list')] = $status;
            }
        }
        $scores = [];
        foreach ($client->rest()->get('contacts/' . $contactId . '/scoreValues')->json()->objects('scoreValues') as $scoreValue) {
            $value = $scoreValue->nullableString('scoreValue');
            if ($scoreValue->string('score') !== '' && is_numeric($value)) {
                $scores[$scoreValue->string('score')] = (float) $value;
            }
        }

        $at = RemoteContactStore::date($now);
        $this->store->merge($connectionId, [$remoteId => ['email' => $email, 'customerId' => $customerId]], $now, static function (string $id, array $state) use ($tags, $lists, $scores, $at): array {
            $state['tags'] = $tags;
            foreach ($lists as $listId => $status) {
                $state['listStatuses'][(string) $listId] ??= ['status' => $status, 'at' => $at, 'source' => RuleDataPuller::SOURCE];
            }
            $state['scores'] = $scores;

            return $state;
        });
    }

    /**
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
                    continue; // deleted meanwhile
                }
                $this->tagIds->save($connectionId, $tag->id, $tag->name);
                $names[$tagId] = $tag->name;
            }
        }

        return array_values(array_unique(array_values(array_intersect_key($names, array_flip($tagIds)))));
    }

    private function email(string $customerId): ?string
    {
        $email = $this->connection->fetchOne('SELECT `email` FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]);

        return \is_string($email) && $email !== '' ? $email : null;
    }
}
