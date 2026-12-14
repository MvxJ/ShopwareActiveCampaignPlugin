<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\Query;

use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\SortDirection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListQuery::class)]
final class ListQueryTest extends TestCase
{
    public function testEncodesFiltersOrdersAndInclude(): void
    {
        $query = new ListQuery(
            limit: 50,
            offset: 100,
            filters: ['email' => 'a@b.cd', 'status' => 1, 'active' => true],
            orders: ['cdate' => SortDirection::Desc],
            include: ['contactLists.list', 'organization'],
            extra: ['search' => 'x'],
        );

        static::assertSame([
            'search' => 'x',
            'limit' => 50,
            'offset' => 100,
            'filters' => ['email' => 'a@b.cd', 'status' => '1', 'active' => '1'],
            'orders' => ['cdate' => 'DESC'],
            'include' => 'contactLists.list,organization',
        ], $query->toQuery());
        static::assertSame(120, $query->withOffset(120)->toQuery()['offset']);
    }

    #[TestWith([0])]
    #[TestWith([101])]
    public function testRejectsInvalidLimit(int $limit): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ListQuery(limit: $limit);
    }

    public function testRejectsNegativeOffset(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ListQuery(offset: -1);
    }
}
