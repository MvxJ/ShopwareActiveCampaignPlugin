<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Webhook;

use Mvx\ActiveCampaign\Webhook\Inbox\DedupeHasher;
use Mvx\ActiveCampaign\Webhook\Security\FailedAuthThrottle;
use Mvx\ActiveCampaign\Webhook\Security\WebhookSignatureVerifier;
use Mvx\ActiveCampaign\Webhook\Security\WebhookTokenStore;
use Mvx\ActiveCampaign\Webhook\Setup\WebhookUrlBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(WebhookSignatureVerifier::class)]
#[CoversClass(DedupeHasher::class)]
#[CoversClass(FailedAuthThrottle::class)]
#[CoversClass(WebhookUrlBuilder::class)]
final class WebhookSecurityTest extends TestCase
{
    public function testSignatureIsAcceptedHexOrBase64(): void
    {
        $secret = WebhookTokenStore::signingSecret('token-a');
        $body = 'type=unsubscribe&contact%5Bid%5D=1';
        $raw = hash_hmac('sha256', $body, $secret, true);

        static::assertTrue(WebhookSignatureVerifier::verify($body, bin2hex($raw), $secret));
        static::assertTrue(WebhookSignatureVerifier::verify($body, strtoupper(bin2hex($raw)), $secret));
        static::assertTrue(WebhookSignatureVerifier::verify($body, 'sha256=' . bin2hex($raw), $secret));
        static::assertTrue(WebhookSignatureVerifier::verify($body, base64_encode($raw), $secret));
        static::assertTrue(WebhookSignatureVerifier::verify($body, rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), $secret));

        static::assertFalse(WebhookSignatureVerifier::verify($body . 'x', bin2hex($raw), $secret), 'changed body');
        static::assertFalse(WebhookSignatureVerifier::verify($body, bin2hex($raw), WebhookTokenStore::signingSecret('token-b')), 'other connection');
        static::assertFalse(WebhookSignatureVerifier::verify($body, '', $secret));
    }

    public function testDedupeHashIgnoresTheOrderOfKeys(): void
    {
        $a = ['type' => 'unsubscribe', 'contact' => ['id' => '1', 'email' => 'a@example.com'], 'list' => '7'];
        $b = ['list' => '7', 'contact' => ['email' => 'a@example.com', 'id' => '1'], 'type' => 'unsubscribe'];

        static::assertSame(DedupeHasher::hash($a), DedupeHasher::hash($b));
        static::assertNotSame(DedupeHasher::hash($a), DedupeHasher::hash(['list' => '8'] + $a));
    }

    public function testFailedAuthenticationsBlockTheIpAfterTheLimit(): void
    {
        $throttle = new FailedAuthThrottle(new ArrayAdapter());
        for ($i = 0; $i < FailedAuthThrottle::LIMIT_PER_MINUTE; ++$i) {
            static::assertFalse($throttle->isBlocked('10.0.0.1'));
            $throttle->fail('10.0.0.1');
        }

        static::assertTrue($throttle->isBlocked('10.0.0.1'));
        static::assertFalse($throttle->isBlocked('10.0.0.2'), 'other IPs are not affected');
    }

    public function testUrlsFollowTheRemovalContract(): void
    {
        $id = str_repeat('ab', 16);
        $url = 'https://shop.example/api/mvx-active-campaign/webhook/' . $id . '/secret-token';

        static::assertTrue(WebhookUrlBuilder::isOfConnection($url, $id));
        static::assertFalse(WebhookUrlBuilder::isOfConnection($url, str_repeat('cd', 16)));
        static::assertSame($id, WebhookUrlBuilder::connectionIdOf($url));
        static::assertNull(WebhookUrlBuilder::connectionIdOf('https://other.example/hook'));
        static::assertSame('https://shop.example/api/mvx-active-campaign/webhook/' . $id . '/***', WebhookUrlBuilder::masked($url));

        static::assertNull(WebhookUrlBuilder::warning('https://shop.example'));
        static::assertSame('not_https', WebhookUrlBuilder::warning('http://shop.example'));
        static::assertSame('local', WebhookUrlBuilder::warning('https://localhost:8000'));
        static::assertSame('local', WebhookUrlBuilder::warning('https://192.168.1.10'));
        static::assertSame('missing', WebhookUrlBuilder::warning(null));
    }
}
