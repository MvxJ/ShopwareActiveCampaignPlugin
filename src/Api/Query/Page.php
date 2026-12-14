<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Query;

/**
 * One page of a list response.
 *
 * @template T
 */
final readonly class Page
{
    /**
     * @param list<T> $items
     * @param array<string, list<array<mixed>>> $included sideloaded collections by type, e.g. "contactLists"
     */
    public function __construct(
        public array $items,
        public ?int $total,
        public int $offset,
        public int $limit,
        public array $included = [],
    ) {
    }

    public function hasMore(): bool
    {
        $count = \count($this->items);
        if ($count === 0 || $count < $this->limit) {
            return false;
        }

        return $this->total === null || $this->offset + $count < $this->total;
    }

    /**
     * @template U
     *
     * @param callable(T): U $mapper
     *
     * @return self<U>
     */
    public function map(callable $mapper): self
    {
        return new self(array_map($mapper, $this->items), $this->total, $this->offset, $this->limit, $this->included);
    }
}
