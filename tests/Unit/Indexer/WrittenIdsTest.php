<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Indexer;

use Mvx\ActiveCampaign\Indexer\WrittenIds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityWriteResult;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityDeletedEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\Event\NestedEventCollection;

#[CoversClass(WrittenIds::class)]
final class WrittenIdsTest extends TestCase
{
    private const A = '0190a1b2c3d4e5f60718293a4b5c6d7e';
    private const B = '0190a1b2c3d4e5f60718293a4b5c6d7f';
    private const C = '0190a1b2c3d4e5f60718293a4b5c6d80';
    private const DRAFT = '0190ffffffffffffffffffffffffffff';

    public function testInsertsAndUpdatesOfTheLiveVersion(): void
    {
        $event = self::event([new EntityWrittenEvent('order', [
            new EntityWriteResult(['id' => strtoupper(self::A), 'versionId' => Defaults::LIVE_VERSION], ['orderNumber' => '1'], 'order', 'insert'),
            new EntityWriteResult(['id' => self::B, 'versionId' => self::DRAFT], ['orderNumber' => '2'], 'order', 'update'),
            new EntityWriteResult(['id' => self::C, 'versionId' => Defaults::LIVE_VERSION], [], 'order', 'delete'),
        ], Context::createDefaultContext())]);

        static::assertSame([self::A], WrittenIds::fromEvent($event, 'order'));
        static::assertSame([], WrittenIds::fromEvent($event, 'customer'));
    }

    public function testUpdatesOfNoiseFieldsAreDropped(): void
    {
        $event = self::event([new EntityWrittenEvent('customer', [
            new EntityWriteResult(self::A, ['id' => self::A, 'lastLogin' => '2026-12-14', 'updatedAt' => '2026-12-14'], 'customer', 'update'),
            new EntityWriteResult(self::B, ['id' => self::B, 'password' => 'x'], 'customer', 'update'),
            new EntityWriteResult(self::C, ['id' => self::C, 'firstName' => 'Max', 'updatedAt' => '2026-12-14'], 'customer', 'update'),
        ], Context::createDefaultContext())]);

        static::assertSame([self::C], WrittenIds::fromEvent($event, 'customer'));
        static::assertSame([self::A, self::B, self::C], WrittenIds::fromEvent($event, 'customer', 'id', []));
    }

    public function testFieldOfACompositeKeyAndDeletesOfChildren(): void
    {
        $event = self::event([
            new EntityWrittenEvent('customer_tag', [
                new EntityWriteResult(['customerId' => self::A, 'tagId' => self::C], [], 'customer_tag', 'insert'),
            ], Context::createDefaultContext()),
            new EntityDeletedEvent('customer_tag', [
                new EntityWriteResult(['customerId' => self::B, 'tagId' => self::C], [], 'customer_tag', 'delete'),
            ], Context::createDefaultContext()),
        ]);

        static::assertSame([self::A], WrittenIds::fromEvent($event, 'customer_tag', 'customerId'));
        static::assertSame([self::A, self::B], WrittenIds::fromEvent($event, 'customer_tag', 'customerId', [], true));
    }

    public function testWritesInADraftContextAreIgnored(): void
    {
        $context = Context::createDefaultContext()->createWithVersionId(self::DRAFT);
        $event = self::event([new EntityWrittenEvent('order_line_item', [
            new EntityWriteResult(['id' => self::A, 'versionId' => Defaults::LIVE_VERSION], ['quantity' => 2], 'order_line_item', 'update'),
        ], $context)], $context);

        static::assertTrue(WrittenIds::isDraft($event));
        static::assertSame([], WrittenIds::fromEvent($event, 'order_line_item'));
    }

    /**
     * @template T of array<string, string>|string
     *
     * @param list<EntityWrittenEvent<T>> $events
     */
    private static function event(array $events, ?Context $context = null): EntityWrittenContainerEvent
    {
        return new EntityWrittenContainerEvent($context ?? Context::createDefaultContext(), new NestedEventCollection($events), []);
    }
}
