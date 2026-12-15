<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Contact\ChannelConsent;

use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsent;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentRecorder;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentSettings;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentStatus;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentStore;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ConsentChannel;
use Mvx\ActiveCampaign\Form\Definition\FormConfig;
use Mvx\ActiveCampaign\Form\Definition\FormFieldDefinition;
use Mvx\ActiveCampaign\Form\Definition\FormFieldType;
use Mvx\ActiveCampaign\Form\Definition\FormVisibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChannelConsentSettings::class)]
#[CoversClass(ChannelConsentRecorder::class)]
#[CoversClass(ChannelConsent::class)]
#[CoversClass(ConsentChannel::class)]
#[CoversClass(FormConfig::class)]
final class ChannelConsentRulesTest extends TestCase
{
    public function testDefaultsAreOffWithSmsOnly(): void
    {
        $settings = ChannelConsentSettings::fromArray([])['settings'];

        static::assertFalse($settings->enabled);
        static::assertFalse($settings->offers(ConsentChannel::Sms), 'nothing is offered while off');
        static::assertFalse($settings->captures('registration'));
        static::assertNull($settings->smsListId, 'the SMS list is off by default');
        static::assertSame(['enabled' => false, 'channels' => ['sms'], 'capturePoints' => ['registration', 'checkout', 'account'], 'smsListId' => null, 'tags' => true, 'defaultPhoneCountry' => null, 'texts' => []], $settings->toArray());
    }

    public function testSettingsRoundTripAndValidation(): void
    {
        ['settings' => $settings, 'errors' => $errors] = ChannelConsentSettings::fromArray([
            'enabled' => true,
            'channels' => ['sms', 'whatsapp', 'sms'],
            'capturePoints' => ['account'],
            'smsListId' => '12',
            'tags' => false,
            'defaultPhoneCountry' => 'pl',
            'texts' => ['whatsapp' => '  WhatsApp please  ', 'fax' => 'x', 'sms' => ''],
        ]);
        static::assertSame([], $errors);
        static::assertTrue($settings->offers(ConsentChannel::WhatsApp));
        static::assertTrue($settings->captures('account'));
        static::assertFalse($settings->captures('checkout'));
        static::assertSame(12, $settings->smsListId);
        static::assertSame('PL', $settings->defaultPhoneCountry);
        static::assertSame('WhatsApp please', $settings->text(ConsentChannel::WhatsApp));
        static::assertNull($settings->text(ConsentChannel::Sms));
        static::assertEquals($settings, ChannelConsentSettings::fromArray($settings->toArray())['settings']);

        $errors = ChannelConsentSettings::fromArray(['enabled' => 'yes', 'channels' => ['fax'], 'capturePoints' => ['popup'], 'smsListId' => 'abc', 'defaultPhoneCountry' => 'XX', 'tags' => 1])['errors'];
        static::assertCount(6, $errors);
        static::assertSame(['Choose at least one channel.'], ChannelConsentSettings::fromArray(['enabled' => true, 'channels' => []])['errors']);
    }

    public function testRecorderParsesOnlyTickedKnownChannels(): void
    {
        static::assertSame(['channels' => [], 'phone' => null], ChannelConsentRecorder::parse(null));
        static::assertSame(['channels' => [], 'phone' => null], ChannelConsentRecorder::parse(['consent' => '1', 'lists' => ['11']]), 'the e-mail consent is not an SMS consent');
        static::assertSame(
            ['channels' => [ConsentChannel::Sms], 'phone' => '600 123 456'],
            ChannelConsentRecorder::parse(['channels' => ['sms' => '1', 'whatsapp' => '0', 'fax' => '1'], 'phone' => ' 600 123 456 ']),
        );
        static::assertSame(['channels' => [ConsentChannel::Sms, ConsentChannel::WhatsApp], 'phone' => null], ChannelConsentRecorder::parse(['channels' => ['sms' => true, 'whatsapp' => 'on'], 'phone' => '']));
    }

    public function testConsentDatesAndFields(): void
    {
        $granted = new ChannelConsent('a', 'b@example.com', null, ConsentChannel::Sms, ChannelConsentStatus::Granted, '+48600123456', 'account', 'text', null, '2026-12-01 10:00:00.000', null);
        $withdrawn = new ChannelConsent('a', 'b@example.com', null, ConsentChannel::WhatsApp, ChannelConsentStatus::Withdrawn, null, 'account', null, null, '2026-12-01 10:00:00.000', '2026-12-05 10:00:00.000');
        static::assertSame('2026-12-01', $granted->changedOn());
        static::assertSame('2026-12-05', $withdrawn->changedOn(), 'the date field holds the withdrawal date');
        static::assertSame(['SW_SMS_CONSENT', 'SW_SMS_CONSENT_DATE', 'SW_WHATSAPP_CONSENT', 'SW_WHATSAPP_CONSENT_DATE'], ConsentChannel::perstags());
        static::assertSame('SW_WHATSAPP_CONSENT_DATE', ConsentChannel::WhatsApp->fieldRequests()[1]->perstag);
        static::assertSame('sw-sms-consent', ConsentChannel::Sms->tag());
        static::assertSame(hash('sha256', 'text'), ChannelConsentStore::textVersion('text'));
    }

    public function testFormsNeedAPhoneField(): void
    {
        $email = new FormFieldDefinition('email', FormFieldType::Email, '', '', true);
        $phone = new FormFieldDefinition('phone', FormFieldType::Tel, '', '', false);

        static::assertSame([], self::config([$email], 'sms_whatsapp')->consentChannels());
        static::assertSame([ConsentChannel::Sms], self::config([$email, $phone], 'sms')->consentChannels());
        static::assertSame([ConsentChannel::Sms, ConsentChannel::WhatsApp], self::config([$email, $phone], 'sms_whatsapp')->consentChannels());
        static::assertSame([], self::config([$email, $phone], 'off')->consentChannels());
        static::assertSame('SMS text', self::config([$email, $phone], 'sms')->consentChannelText(ConsentChannel::Sms));
    }

    /**
     * @param list<FormFieldDefinition> $fields
     */
    private static function config(array $fields, string $mode): FormConfig
    {
        return new FormConfig('slot', 'mvx-ac-form', 'c', $fields, null, [], null, false, '', '', '', '', FormVisibility::All, null, $mode, 'SMS text', '');
    }
}
