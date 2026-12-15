<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Coupon;

use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStatus;
use Mvx\ActiveCampaign\Coupon\Assignment\CouponAssignment;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignInput;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignKey;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignStatus;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Mvx\ActiveCampaign\Coupon\Issue\ReissueRule;
use Mvx\ActiveCampaign\Coupon\Pool\PromotionState;
use Mvx\ActiveCampaign\Coupon\Redemption\CouponRedemptionSubscriber;
use Mvx\ActiveCampaign\Coupon\Webhook\CouponRequest;
use Mvx\ActiveCampaign\Coupon\Webhook\CouponUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;

#[CoversClass(CampaignKey::class)]
#[CoversClass(CampaignInput::class)]
#[CoversClass(ReissueRule::class)]
#[CoversClass(PromotionState::class)]
#[CoversClass(CouponRequest::class)]
#[CoversClass(CouponUrl::class)]
#[CoversClass(CouponCampaign::class)]
final class CouponRulesTest extends TestCase
{
    public function testCampaignKeysAndFieldNames(): void
    {
        static::assertSame('win-back', CampaignKey::normalize(' Win Back! '));
        static::assertNull(CampaignKey::normalize('***'));
        static::assertNull(CampaignKey::normalize(str_repeat('a', 33)));
        static::assertTrue(CampaignKey::isValid('birthday_2026'));
        static::assertFalse(CampaignKey::isValid('-welcome'));
        static::assertFalse(CampaignKey::isValid('Welcome'));
        static::assertSame('SW_COUPON_WIN_BACK', CampaignKey::fieldPerstag('win-back'));
        static::assertSame('coupon-redeemed-win-back', CampaignKey::defaultRedeemedTag('win-back'));
    }

    public function testCampaignInputIsCheckedAndTheKeyCannotChange(): void
    {
        ['input' => $input, 'errors' => $errors] = CampaignInput::fromArray(['key' => 'x y', 'name' => '', 'refillBatch' => 0, 'codeTtlDays' => 9999, 'redeemedTag' => 'a,b', 'promotionId' => 'nope']);
        static::assertNull($input);
        static::assertSame(['name', 'promotionId', 'refillBatch', 'codeTtlDays', 'redeemedTag'], array_keys($errors));

        ['input' => $input] = CampaignInput::fromArray(['key' => 'Welcome', 'name' => 'Welcome', 'fieldId' => '12', 'fieldPerstag' => 'SW_COUPON_WELCOME', 'maxCodes' => '']);
        static::assertNotNull($input);
        static::assertSame(['welcome', 12, null, 50, 200, true, true], [$input->key, $input->fieldId, $input->maxCodes, $input->lowWatermark, $input->refillBatch, $input->trackRedeemed, $input->active]);

        ['input' => $changed] = CampaignInput::fromArray(['key' => 'other', 'active' => false], self::campaign());
        static::assertNotNull($changed);
        static::assertSame(['welcome', 'Welcome', false, 7], [$changed->key, $changed->name, $changed->active, $changed->codeTtlDays]);
    }

    /**
     * @return iterable<string, array{CouponAssignment, ?string}>
     */
    public static function assignments(): iterable
    {
        $now = new \DateTimeImmutable('2026-12-15 12:00:00');
        $base = static fn (?string $codeId = 'code', bool $used = false, string $promotionId = 'p', ?\DateTimeImmutable $expiresAt = null): CouponAssignment => new CouponAssignment(
            'a',
            'c',
            $codeId,
            'X',
            '1',
            AssignmentStatus::Sent,
            $expiresAt ?? $now->modify('+1 day'),
            true,
            $used,
            $promotionId,
        );

        yield 'usable' => [$base(), null];
        yield 'deleted' => [$base(codeId: null), 'code_missing'];
        yield 'used' => [$base(used: true), 'code_used'];
        yield 'other promotion' => [$base(promotionId: 'q'), 'promotion_changed'];
        yield 'expired' => [$base(expiresAt: $now->modify('-1 second')), 'code_expired'];
    }

    #[DataProvider('assignments')]
    public function testReissueOnlyWhenTheCodeIsUnusable(CouponAssignment $assignment, ?string $reason): void
    {
        static::assertSame($reason, ReissueRule::reason($assignment, 'p', new \DateTimeImmutable('2026-12-15 12:00:00')));
    }

    public function testPromotionProblems(): void
    {
        $now = new \DateTimeImmutable('2026-12-15');
        static::assertSame('promotion_missing', (new PromotionState(false))->problem($now));
        static::assertSame('promotion_inactive', (new PromotionState(true, false, true, true))->problem($now));
        static::assertSame('individual_codes_off', (new PromotionState(true, true, true, false))->problem($now));
        static::assertSame('promotion_expired', (new PromotionState(true, true, true, true, 'A%d', null, $now->modify('-1 day')))->problem($now));
        static::assertNull((new PromotionState(true, true, true, true, 'A%d', null, $now->modify('+1 day')))->problem($now));
    }

    public function testAutomationRequestsNeedAContactIdOrAnEmailAddress(): void
    {
        $both = CouponRequest::fromArray(['contact' => ['id' => '42', 'email' => ' Anna@Example.com ', 'fields' => ['1' => 'x']]]);
        static::assertNotNull($both);
        static::assertSame([42, 'anna@example.com'], [$both->contactId, $both->email]);
        static::assertSame(42, CouponRequest::fromArray(['contact' => ['id' => 42]])?->contactId);
        static::assertSame('ben@example.com', CouponRequest::fromArray(['contact' => ['email' => 'ben@example.com']])?->email);
        static::assertSame(7, CouponRequest::fromArray(['contact_id' => '7'])?->contactId, 'flat keys of a JSON body');
        static::assertNull(CouponRequest::fromArray(['contact' => ['id' => '0', 'email' => 'no-mail']]));
        static::assertNull(CouponRequest::fromArray([]));

        $inbox = $both->toInbox('welcome');
        static::assertSame(['type' => 'coupon_request', 'campaign' => 'welcome', 'contact' => ['id' => '42', 'email' => 'anna@example.com']], $inbox);
        $minute = new \DateTimeImmutable('2026-12-15 12:00:10');
        static::assertSame(CouponRequest::dedupeData($inbox, $minute), CouponRequest::dedupeData($inbox, $minute->modify('+40 seconds')));
        static::assertNotSame(CouponRequest::dedupeData($inbox, $minute), CouponRequest::dedupeData($inbox, $minute->modify('+60 seconds')));
    }

    public function testUrlsAndRedeemedCodes(): void
    {
        $url = CouponUrl::build('https://shop.example/', str_repeat('a', 32), 'secret-token', 'welcome');
        static::assertSame('https://shop.example/api/mvx-active-campaign/coupon/' . str_repeat('a', 32) . '/secret-token/welcome', $url);
        static::assertStringNotContainsString('secret-token', CouponUrl::masked($url));
        static::assertStringEndsWith('/***/welcome', CouponUrl::masked($url));

        $promotion = new OrderLineItemEntity();
        $promotion->setType('promotion');
        $promotion->setPayload(['code' => 'ABC', 'promotionId' => 'AB12']);
        $product = new OrderLineItemEntity();
        $product->setType('product');
        $product->setPayload(['code' => 'nope', 'promotionId' => 'x']);
        $automatic = new OrderLineItemEntity();
        $automatic->setType('promotion');
        $automatic->setPayload(['code' => '', 'promotionId' => 'cd']);
        static::assertSame(['ABC' => 'ab12'], CouponRedemptionSubscriber::codes([$promotion, $product, $automatic]));

        static::assertSame('coupon-redeemed-welcome', self::campaign()->redeemedTag());
        static::assertSame(CampaignStatus::Ok->value, self::campaign()->toArray()['status']);
        static::assertTrue(CampaignStatus::Broken->needsAttention());
        static::assertFalse(CampaignStatus::Low->needsAttention());
    }

    private static function campaign(): CouponCampaign
    {
        return new CouponCampaign('c', 'conn', 'welcome', 'Welcome', null, 1, 'SW_COUPON_WELCOME', 50, 200, null, 7, null, true, true, CampaignStatus::Ok, null, null);
    }
}
