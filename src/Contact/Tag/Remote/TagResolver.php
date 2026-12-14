<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Remote;

use Mvx\ActiveCampaign\Api\Resource\Tag\TagClient;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;
use Symfony\Component\Lock\LockFactory;

/**
 * ActiveCampaign tag id of a tag name: cache, then a search by name, then creation under a lock
 * per connection and name with a second search inside the lock, so that parallel workers never
 * create the same tag twice.
 *
 * @todo sandbox whether POST /tags rejects a duplicate name (assumed: it does not, hence the lock)
 */
final readonly class TagResolver
{
    public const LOCK_TTL_SECONDS = 30.0;

    public function __construct(
        private TagIdStoreInterface $store,
        private LockFactory $lockFactory,
    ) {
    }

    public function idFor(TagClient $tags, string $connectionId, string $name): int
    {
        return $this->store->find($connectionId, TagPlan::key($name)) ?? $this->ensure($tags, $connectionId, $name)[0];
    }

    /**
     * Finds or creates the tag without trusting the cache first.
     *
     * @return array{int, bool} tag id, whether it was created
     */
    public function ensure(TagClient $tags, string $connectionId, string $name): array
    {
        $name = trim($name);
        $tag = $tags->findByName($name);
        if ($tag !== null) {
            $this->store->save($connectionId, $tag->id, $tag->name);

            return [$tag->id, false];
        }

        $lock = $this->lockFactory->createLock('mvx_ac_tag.' . sha1($connectionId . '|' . TagPlan::key($name)), self::LOCK_TTL_SECONDS);
        $lock->acquire(true);
        try {
            // another worker may have created it meanwhile (its id is cached before the lock is released)
            $id = $this->store->find($connectionId, TagPlan::key($name)) ?? $tags->findByName($name)?->id;
            $created = $id === null;
            $id ??= $tags->create($name)->id;
            $this->store->save($connectionId, $id, $name);

            return [$id, $created];
        } finally {
            $lock->release();
        }
    }

    public function forget(string $connectionId, string $name): void
    {
        $this->store->forget($connectionId, TagPlan::key($name));
    }
}
