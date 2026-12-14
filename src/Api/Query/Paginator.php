<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Query;

use Mvx\ActiveCampaign\Api\Http\ApiResponse;
use Mvx\ActiveCampaign\Api\Http\RestClient;

/**
 * Offset pagination over a v3 collection. Stops at meta.total or at the first short page.
 */
final readonly class Paginator
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    /**
     * @return Page<array<mixed>>
     */
    public function page(string $path, string $collectionKey, ?ListQuery $query = null): Page
    {
        $query ??= new ListQuery();

        return self::toPage($this->rest->get($path, $query->toQuery()), $collectionKey, $query);
    }

    /**
     * @return \Generator<int, array<mixed>>
     */
    public function iterate(string $path, string $collectionKey, ?ListQuery $query = null): \Generator
    {
        $query ??= new ListQuery();

        do {
            $page = $this->page($path, $collectionKey, $query);
            foreach ($page->items as $item) {
                yield $item;
            }
            $query = $query->withOffset($query->offset + \count($page->items));
        } while ($page->hasMore());
    }

    /**
     * @return Page<array<mixed>>
     */
    public static function toPage(ApiResponse $response, string $collectionKey, ListQuery $query): Page
    {
        $json = $response->json();
        $items = array_map(static fn ($item): array => $item->raw(), $json->objects($collectionKey));

        $included = [];
        foreach ($response->data as $key => $value) {
            if (\is_string($key) && $key !== $collectionKey && $key !== 'meta' && \is_array($value) && array_is_list($value)) {
                $included[$key] = array_values(array_filter($value, 'is_array'));
            }
        }

        return new Page($items, $json->object('meta')->nullableInt('total'), $query->offset, $query->limit, $included);
    }
}
