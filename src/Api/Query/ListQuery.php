<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Query;

/**
 * Pagination, filters, ordering and sideloading of a list request:
 * ?limit=&offset=&filters[field]=&orders[field]=ASC&include=a,b.c
 */
final readonly class ListQuery
{
    public const MAX_LIMIT = 100;

    /**
     * @param array<string, scalar> $filters
     * @param array<string, SortDirection> $orders
     * @param list<string> $include sideloaded relations, e.g. "contactLists.list"
     * @param array<string, scalar|array<mixed>> $extra additional query parameters (e.g. "search", "email")
     */
    public function __construct(
        public int $limit = self::MAX_LIMIT,
        public int $offset = 0,
        public array $filters = [],
        public array $orders = [],
        public array $include = [],
        public array $extra = [],
    ) {
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new \InvalidArgumentException(\sprintf('The limit must be between 1 and %d, %d given.', self::MAX_LIMIT, $limit));
        }

        if ($offset < 0) {
            throw new \InvalidArgumentException('The offset must not be negative.');
        }
    }

    public function withOffset(int $offset): self
    {
        return new self($this->limit, $offset, $this->filters, $this->orders, $this->include, $this->extra);
    }

    /**
     * @param array<string, scalar|array<mixed>> $extra
     */
    public function withExtra(array $extra): self
    {
        return new self($this->limit, $this->offset, $this->filters, $this->orders, $this->include, $extra + $this->extra);
    }

    /**
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        $query = $this->extra;
        $query['limit'] = $this->limit;
        $query['offset'] = $this->offset;

        if ($this->filters !== []) {
            $query['filters'] = array_map(
                static fn (bool|float|int|string $value): string => \is_bool($value) ? ($value ? '1' : '0') : (string) $value,
                $this->filters,
            );
        }

        if ($this->orders !== []) {
            $query['orders'] = array_map(static fn (SortDirection $direction): string => $direction->value, $this->orders);
        }

        if ($this->include !== []) {
            $query['include'] = implode(',', $this->include);
        }

        return $query;
    }
}
