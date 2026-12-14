<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Contact\Tag;

use Mvx\ActiveCampaign\Contact\Tag\Remote\TagIdStoreInterface;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;

final class InMemoryTagIdStore implements TagIdStoreInterface
{
    /** @var array<string, int> */
    public array $ids = [];

    public function find(string $connectionId, string $nameLower): ?int
    {
        return $this->ids[$connectionId . '|' . $nameLower] ?? null;
    }

    public function save(string $connectionId, int $tagId, string $name): void
    {
        $this->ids[$connectionId . '|' . TagPlan::key($name)] = $tagId;
    }

    public function forget(string $connectionId, string $nameLower): void
    {
        unset($this->ids[$connectionId . '|' . $nameLower]);
    }
}
