<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Remote;

/**
 * Cache of ActiveCampaign tag ids per connection and lower-case tag name. A hint only: a stale id
 * is detected by ActiveCampaign (404) and forgotten.
 */
interface TagIdStoreInterface
{
    public function find(string $connectionId, string $nameLower): ?int;

    public function save(string $connectionId, int $tagId, string $name): void;

    public function forget(string $connectionId, string $nameLower): void;
}
