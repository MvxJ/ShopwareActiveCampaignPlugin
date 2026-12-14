<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Sync\State;

use Mvx\ActiveCampaign\Sync\State\ChangeDecision;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SyncEntity::class)]
#[CoversClass(ChangeDecision::class)]
final class SyncEntityTest extends TestCase
{
    public function testColumns(): void
    {
        static::assertSame('customer_id', SyncEntity::Customer->fkColumn());
        static::assertSame('newsletter_recipient_id', SyncEntity::NewsletterRecipient->fkColumn());
        static::assertNull(SyncEntity::Customer->versionColumn());
        static::assertNull(SyncEntity::NewsletterRecipient->versionColumn());
        static::assertSame('order_version_id', SyncEntity::Order->versionColumn());
        static::assertSame('product_version_id', SyncEntity::Product->versionColumn());
        static::assertSame(['customer_id', 'newsletter_recipient_id', 'order_id', 'product_id'], SyncEntity::fkColumns());
    }

    public function testOnlyEnqueueDispatches(): void
    {
        static::assertTrue(ChangeDecision::Enqueue->shouldDispatch());
        static::assertFalse(ChangeDecision::Unchanged->shouldDispatch());
        static::assertFalse(ChangeDecision::AlreadyQueued->shouldDispatch());
    }
}
