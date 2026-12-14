<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\Query;

use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Paginator::class)]
#[CoversClass(Page::class)]
final class PaginatorTest extends TestCase
{
    public function testFollowsMetaTotal(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            self::page([1, 2], 5),
            self::page([3, 4], 5),
            self::page([5], 5),
        );

        $ids = array_map(
            static fn (array $item): mixed => $item['id'],
            iterator_to_array((new Paginator($env->rest()))->iterate('tags', 'tags', new ListQuery(limit: 2)), false),
        );

        static::assertSame(['1', '2', '3', '4', '5'], $ids);
        static::assertCount(3, $env->requests);
        static::assertStringContainsString('limit=2&offset=2', $env->requests[1]['url']);
        static::assertStringContainsString('limit=2&offset=4', $env->requests[2]['url']);
    }

    public function testStopsAtTotalWithoutExtraRequest(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(self::page([1, 2], 4), self::page([3, 4], 4));

        $items = iterator_to_array((new Paginator($env->rest()))->iterate('tags', 'tags', new ListQuery(limit: 2)), false);

        static::assertCount(4, $items);
        static::assertCount(2, $env->requests);
    }

    public function testStopsAtShortPageWithoutMeta(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(ApiTestEnvironment::json(['tags' => [['id' => '1']]]));

        static::assertCount(1, iterator_to_array((new Paginator($env->rest()))->iterate('tags', 'tags', new ListQuery(limit: 2)), false));
    }

    public function testEmptyCollection(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(ApiTestEnvironment::json(['tags' => [], 'meta' => ['total' => '0']]));

        $page = (new Paginator($env->rest()))->page('tags', 'tags');

        static::assertSame([], $page->items);
        static::assertSame(0, $page->total);
        static::assertFalse($page->hasMore());
    }

    public function testSideloadedCollectionsAreIncluded(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(ApiTestEnvironment::json(ApiTestEnvironment::fixture('contacts_page')));

        $page = (new Paginator($env->rest()))->page('contacts', 'contacts', new ListQuery(limit: 2, include: ['contactLists.list']));

        static::assertCount(2, $page->items);
        static::assertSame(['contactLists', 'lists'], array_keys($page->included));
        static::assertSame('Newsletter', $page->included['lists'][0]['name']);
        static::assertStringContainsString('include=contactLists.list', $env->requests[0]['url']);
    }

    /**
     * @param list<int> $ids
     */
    private static function page(array $ids, int $total): \Symfony\Component\HttpClient\Response\MockResponse
    {
        return ApiTestEnvironment::json([
            'tags' => array_map(static fn (int $id): array => ['id' => (string) $id, 'tag' => 't' . $id], $ids),
            'meta' => ['total' => (string) $total],
        ]);
    }
}
