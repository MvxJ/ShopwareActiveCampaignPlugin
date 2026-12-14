<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Form;

use Mvx\ActiveCampaign\Form\Abuse\Honeypot;
use Mvx\ActiveCampaign\Form\Embed\EmbedUrlBuilder;
use Mvx\ActiveCampaign\Form\Queue\SubmitFormHandler;
use Mvx\ActiveCampaign\Form\Submission\ConfirmToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfirmToken::class)]
#[CoversClass(EmbedUrlBuilder::class)]
#[CoversClass(Honeypot::class)]
#[CoversClass(SubmitFormHandler::class)]
final class FormHelpersTest extends TestCase
{
    public function testConfirmTokensAreRandomAndOnlyTheirHashIsCompared(): void
    {
        $token = ConfirmToken::generate();

        static::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $token);
        static::assertNotSame($token, ConfirmToken::generate());
        static::assertTrue(ConfirmToken::matches($token, ConfirmToken::hash($token)));
        static::assertFalse(ConfirmToken::matches($token . 'x', ConfirmToken::hash($token)));
        static::assertFalse(ConfirmToken::matches('', ConfirmToken::hash('')));
        static::assertFalse(ConfirmToken::matches($token, null));
    }

    public function testEmbedUrlsOnlyUseActivehostedHosts(): void
    {
        static::assertSame('https://shop.activehosted.com/f/embed.php?id=4', EmbedUrlBuilder::scriptUrl('https://Shop.activehosted.com/', 4));
        static::assertSame('https://shop.activehosted.com/f/embed.php?id=4', EmbedUrlBuilder::scriptUrl('shop.activehosted.com', 4));
        static::assertNull(EmbedUrlBuilder::scriptUrl('evil.example.com', 4));
        static::assertNull(EmbedUrlBuilder::scriptUrl('shop.activehosted.com.evil.com', 4));
        static::assertNull(EmbedUrlBuilder::scriptUrl('shop.activehosted.com', 0));
        static::assertNull(EmbedUrlBuilder::scriptUrl('', 4));
    }

    public function testTheEmbedHostIsSuggestedFromTheApiUrl(): void
    {
        static::assertSame('myshop.activehosted.com', EmbedUrlBuilder::suggestHost('https://myshop.api-us1.com'));
        static::assertSame('my-shop.activehosted.com', EmbedUrlBuilder::suggestHost('https://My-Shop.api-us12.com/api/3'));
        static::assertNull(EmbedUrlBuilder::suggestHost('https://example.com'));
        static::assertNull(EmbedUrlBuilder::suggestHost('nope'));
    }

    public function testHoneypot(): void
    {
        static::assertFalse(Honeypot::isTriggered(null));
        static::assertFalse(Honeypot::isTriggered(''));
        static::assertFalse(Honeypot::isTriggered('  '));
        static::assertTrue(Honeypot::isTriggered('http://spam'));
        static::assertTrue(Honeypot::isTriggered(['x']));
    }

    public function testContactPayloadSendsOnlyFilledValues(): void
    {
        $payload = SubmitFormHandler::contactPayload('a@example.com', [
            'email' => 'a@example.com',
            'firstName' => ' Ann ',
            'lastName' => '',
            'field:4' => ['x', 'y'],
            'field:5' => '  ',
            'field:6' => 'Gold',
        ])->toArray();

        static::assertSame([
            'contact' => [
                'email' => 'a@example.com',
                'firstName' => 'Ann',
                'fieldValues' => [['field' => '4', 'value' => '||x||y||'], ['field' => '6', 'value' => 'Gold']],
            ],
        ], $payload);
    }
}
