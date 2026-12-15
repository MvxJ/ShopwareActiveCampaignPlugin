<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\ProductAlert;

use Mvx\ActiveCampaign\ProductAlert\Alert\AlertStatus;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertType;
use Mvx\ActiveCampaign\ProductAlert\Delivery\AlertContent;
use Mvx\ActiveCampaign\ProductAlert\Delivery\AlertField;
use Mvx\ActiveCampaign\ProductAlert\Delivery\UnsubscribeSigner;
use Mvx\ActiveCampaign\ProductAlert\Detection\AlertState;
use Mvx\ActiveCampaign\ProductAlert\Detection\Observation;
use Mvx\ActiveCampaign\ProductAlert\Detection\PriceDropRule;
use Mvx\ActiveCampaign\ProductAlert\Detection\StockRule;
use Mvx\ActiveCampaign\ProductAlert\Detection\Transition;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertConsentMode;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertDoubleOptIn;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettings;
use Mvx\ActiveCampaign\Tracking\Event\CustomEventName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StockRule::class)]
#[CoversClass(PriceDropRule::class)]
#[CoversClass(Transition::class)]
#[CoversClass(AlertSettings::class)]
#[CoversClass(AlertConsentMode::class)]
#[CoversClass(AlertDoubleOptIn::class)]
#[CoversClass(UnsubscribeSigner::class)]
#[CoversClass(AlertContent::class)]
#[CoversClass(AlertType::class)]
final class ProductAlertRulesTest extends TestCase
{
    private const PRODUCT = '0190a1b2c3d4e5f60718293a4b5c6d7e';
    private const CHANNEL = '98432def39fc4624b33213a56b8c944d';
    private const CURRENCY = 'b7d2554b0ce847cd82f3ac9bd1c0dfca';

    public function testPurchasability(): void
    {
        static::assertTrue(StockRule::inStock(true, 0, false, 1), 'products that are not closeout can always be bought');
        static::assertFalse(StockRule::inStock(true, 0, true, 1));
        static::assertFalse(StockRule::inStock(true, 2, true, 3), 'below the minimum purchase');
        static::assertTrue(StockRule::inStock(true, 3, true, 3));
        static::assertTrue(StockRule::inStock(true, 1, true, null));
        static::assertFalse(StockRule::inStock(false, 10, false, 1));
    }

    public function testDropMathsIncludesTheThresholdItself(): void
    {
        static::assertSame(10.0, PriceDropRule::dropPercent(100.0, 90.0));
        static::assertTrue(PriceDropRule::isDrop(100.0, 90.0, 10.0));
        static::assertFalse(PriceDropRule::isDrop(100.0, 90.01, 10.0));
        static::assertTrue(PriceDropRule::isDrop(19.99, 17.99, 10.0), '10.005 %');
        static::assertFalse(PriceDropRule::isDrop(100.0, 110.0, 10.0));
        static::assertSame(0.0, PriceDropRule::dropPercent(0.0, 10.0));

        static::assertTrue(PriceDropRule::alertDue(100.0, null, 90.0, 10.0));
        static::assertFalse(PriceDropRule::alertDue(100.0, null, 95.0, 10.0));
        static::assertTrue(PriceDropRule::alertDue(100.0, 96.0, 95.0, 10.0), 'a target price wins over the threshold');
        static::assertFalse(PriceDropRule::alertDue(100.0, 80.0, 85.0, 10.0));
        static::assertFalse(PriceDropRule::alertDue(null, null, 1.0, 10.0));
    }

    public function testFirstSightIsTheBaseline(): void
    {
        $at = new \DateTimeImmutable('2026-12-01 10:00:00');
        $transition = $this->evaluate(null, new Observation(true, 50.0), $at);

        static::assertFalse($transition->backInStock);
        static::assertFalse($transition->priceChanged);
        static::assertNull($transition->wishlistReference);
        static::assertEquals(new AlertState(self::PRODUCT, self::CHANNEL, self::CURRENCY, true, 50.0, 50.0, $at, null), $transition->state);
    }

    public function testFlappingStartsANewAvailabilityEachTime(): void
    {
        $t0 = new \DateTimeImmutable('2026-12-01 10:00:00');
        $state = $this->evaluate(null, new Observation(false, 50.0), $t0)->state;

        $up = $this->evaluate($state, new Observation(true, 50.0), $t0->modify('+1 minute'));
        static::assertTrue($up->backInStock);
        static::assertEquals($t0->modify('+1 minute'), $up->state->availableSince);

        $down = $this->evaluate($up->state, new Observation(false, 50.0), $t0->modify('+2 minutes'));
        static::assertFalse($down->backInStock);
        static::assertNull($down->state->availableSince);

        $again = $this->evaluate($down->state, new Observation(true, 50.0), $t0->modify('+3 minutes'));
        static::assertTrue($again->backInStock);
        static::assertEquals($t0->modify('+3 minutes'), $again->state->availableSince, 'the settle message of the first rise no longer matches');

        $still = $this->evaluate($again->state, new Observation(true, 50.0), $t0->modify('+4 minutes'));
        static::assertFalse($still->backInStock);
        static::assertEquals($again->state->availableSince, $still->state->availableSince);
    }

    public function testReferenceAddsUpSmallCutsAndFollowsRises(): void
    {
        $at = new \DateTimeImmutable();
        $state = $this->evaluate(null, new Observation(true, 100.0), $at)->state;

        $first = $this->evaluate($state, new Observation(true, 95.0), $at);
        static::assertTrue($first->priceChanged);
        static::assertNull($first->wishlistReference, '5 % is below the threshold');
        static::assertSame(100.0, $first->state->referencePrice);

        $second = $this->evaluate($first->state, new Observation(true, 90.0), $at);
        static::assertSame(100.0, $second->wishlistReference, 'two cuts of 5 % reach 10 %');
        static::assertSame(90.0, $second->state->referencePrice);

        $rise = $this->evaluate($second->state, new Observation(true, 120.0), $at);
        static::assertSame(120.0, $rise->state->referencePrice, 'a rise moves the reference up');
        $drop = $this->evaluate($rise->state, new Observation(true, 108.0), $at);
        static::assertSame(120.0, $drop->wishlistReference);

        $unchanged = $this->evaluate($drop->state, new Observation(true, 108.0), $at);
        static::assertFalse($unchanged->priceChanged);

        $outOfStock = $this->evaluate($drop->state, new Observation(false, 50.0), $at);
        static::assertNull($outOfStock->wishlistReference, 'no drop is reported while the product cannot be bought');
        static::assertSame(108.0, $outOfStock->state->referencePrice);
    }

    public function testSettingsDefaultsValidationAndRoundTrip(): void
    {
        $defaults = new AlertSettings();
        static::assertSame([10.0, 90, 10, 24, 30, AlertDoubleOptIn::Guests, AlertConsentMode::Transactional], [
            $defaults->thresholdPercent, $defaults->ttlDays, $defaults->settleMinutes, $defaults->cooldownHours,
            $defaults->contactGapMinutes, $defaults->doubleOptIn, $defaults->consentMode,
        ]);
        static::assertEquals($defaults, AlertSettings::fromArray([])['settings']);

        ['settings' => $settings, 'errors' => $errors] = AlertSettings::fromArray([
            'priceDrop' => false, 'thresholdPercent' => '12.5', 'wishlistPriceDrop' => true, 'doubleOptIn' => 'never',
            'consentMode' => 'marketing_optional', 'listId' => 7, 'settleMinutes' => 0, 'ttlDays' => '30',
        ]);
        static::assertSame([], $errors);
        static::assertFalse($settings->isTypeEnabled(AlertType::PriceDrop));
        static::assertTrue($settings->isTypeEnabled(AlertType::BackInStock));
        static::assertEquals($settings, AlertSettings::fromArray($settings->toArray())['settings']);
        static::assertSame([12.5, 7, 0, 30], [$settings->thresholdPercent, $settings->listId, $settings->settleMinutes, $settings->ttlDays]);

        ['errors' => $errors] = AlertSettings::fromArray(['thresholdPercent' => 95, 'ttlDays' => 0, 'doubleOptIn' => 'sometimes', 'consentMode' => 'x', 'backInStock' => 'yes', 'cooldownHours' => 'a']);
        static::assertCount(6, $errors);
    }

    /**
     * @return iterable<string, array{AlertConsentMode, bool, bool, bool}>
     */
    public static function consentMatrix(): iterable
    {
        yield 'transactional, ticked' => [AlertConsentMode::Transactional, true, true, false];
        yield 'transactional, empty' => [AlertConsentMode::Transactional, false, true, false];
        yield 'optional, ticked' => [AlertConsentMode::MarketingOptional, true, true, true];
        yield 'optional, empty' => [AlertConsentMode::MarketingOptional, false, true, false];
        yield 'required, ticked' => [AlertConsentMode::MarketingRequired, true, true, true];
        yield 'required, empty' => [AlertConsentMode::MarketingRequired, false, false, false];
    }

    #[DataProvider('consentMatrix')]
    public function testConsentModes(AlertConsentMode $mode, bool $checked, bool $accepted, bool $newsletter): void
    {
        static::assertSame($accepted, $mode->accepts($checked));
        static::assertSame($newsletter, $mode->subscribesNewsletter($checked), 'unticked always means notification only');
        static::assertSame($mode !== AlertConsentMode::Transactional, $mode->showsCheckbox());
    }

    public function testDoubleOptInModes(): void
    {
        static::assertSame([true, false], [AlertDoubleOptIn::Guests->required(false), AlertDoubleOptIn::Guests->required(true)]);
        static::assertSame([true, true], [AlertDoubleOptIn::Always->required(false), AlertDoubleOptIn::Always->required(true)]);
        static::assertSame([false, false], [AlertDoubleOptIn::Never->required(false), AlertDoubleOptIn::Never->required(true)]);
        static::assertTrue(AlertStatus::Pending->isOpen());
        static::assertFalse(AlertStatus::Notified->isOpen());
    }

    public function testUnsubscribeSignature(): void
    {
        $signer = new UnsubscribeSigner('secret-a');
        $id = '0190a1b2c3d4e5f60718293a4b5c6d7e';
        $url = $signer->url(strtoupper($id), 'https://shop.example/');

        static::assertStringStartsWith('https://shop.example/mvx-active-campaign/product-alert/unsubscribe/' . $id . '/', $url);
        static::assertTrue($signer->verify($id, $signer->sign($id)));
        static::assertFalse($signer->verify($id, ''));
        static::assertFalse($signer->verify('1190a1b2c3d4e5f60718293a4b5c6d7e', $signer->sign($id)));
        static::assertFalse((new UnsubscribeSigner('secret-b'))->verify($id, $signer->sign($id)));
        static::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $signer->sign($id));
    }

    public function testEventNamesFieldsAndPrices(): void
    {
        static::assertSame(['back_in_stock', 'price_drop'], AlertType::eventNames());
        static::assertSame('sw-alert-price-drop', AlertType::PriceDrop->tag());
        static::assertNull(CustomEventName::normalize('back_in_stock'), 'reserved for the product alerts');
        static::assertCount(8, AlertField::cases());
        static::assertSame('SW_ALERT_UNSUBSCRIBE_URL', AlertField::UnsubscribeUrl->request()->perstag);

        $content = new AlertContent('Shirt', 'SW-1', 'https://u', 'https://i', AlertContent::formatPrice(9.5), AlertContent::formatPrice(null), 'EUR', 'price_drop', '');
        static::assertSame('9.50', $content->fields()['SW_ALERT_PRICE']);
        static::assertSame('', $content->fields()['SW_ALERT_OLD_PRICE']);
        static::assertSame('1234.57', AlertContent::formatPrice(1234.567));
    }

    private function evaluate(?AlertState $previous, Observation $observation, \DateTimeImmutable $at): Transition
    {
        return Transition::evaluate($previous, self::PRODUCT, self::CHANNEL, self::CURRENCY, $observation, 10.0, $at);
    }
}
