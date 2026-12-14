<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Tracking;

use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\BaseUrl;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\Resource\Tracking\TrackingSetupClient;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use Mvx\ActiveCampaign\Tracking\Setup\DomainWhitelister;
use Mvx\ActiveCampaign\Tracking\Setup\EventNameRegistrar;
use Mvx\ActiveCampaign\Tracking\Setup\TrackingCodeParser;
use Mvx\ActiveCampaign\Tracking\Setup\TrackingHosts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(DomainWhitelister::class)]
#[CoversClass(EventNameRegistrar::class)]
#[CoversClass(TrackingCodeParser::class)]
#[CoversClass(TrackingHosts::class)]
#[CoversClass(TrackingSetupClient::class)]
final class TrackingSetupTest extends TestCase
{
    public function testParsesTheAccountIdOfPrismAndDiffuserSnippets(): void
    {
        $prism = "<script>(function(e,t,o,n,p,r,i){})(window,document,'https://prism.app-us1.com/prism.js','pgo');\npgo('setAccount', '650000123');\npgo('setTrackByDefault', true);\npgo('process');</script>";
        static::assertSame('650000123', TrackingCodeParser::accountId($prism));
        static::assertSame('89', TrackingCodeParser::accountId('vgo("setAccount", 89); vgo("process");'));
        static::assertNull(TrackingCodeParser::accountId('<script>nothing</script>'));
    }

    public function testHostsAreLowercaseUniqueAndWithoutPortOrPath(): void
    {
        static::assertSame(
            ['de.shop.test', 'shop.test'],
            TrackingHosts::hosts(['https://Shop.test/en', 'http://shop.test:8080', 'https://de.shop.test.', 'not a url', 'https://shop.test']),
        );
    }

    public function testWhitelistAddsOnlyMissingDomainsAndNeverDeletes(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            new MockResponse('{"siteTrackingDomains":[{"name":"shop.test"},{"name":"blog.other.test"}]}'),
            new MockResponse('{"siteTrackingDomain":{"name":"de.shop.test"}}', ['http_code' => 201]),
            new MockResponse('{"errors":[{"title":"Domain already exists"}]}', ['http_code' => 422]),
        );

        $result = DomainWhitelister::whitelist($this->client($env), ['de.shop.test', 'fr.shop.test', 'shop.test']);

        static::assertSame([
            ['host' => 'de.shop.test', 'status' => DomainWhitelister::STATUS_ADDED],
            ['host' => 'fr.shop.test', 'status' => DomainWhitelister::STATUS_LISTED],
            ['host' => 'shop.test', 'status' => DomainWhitelister::STATUS_LISTED],
        ], $result);
        static::assertSame(['GET', 'POST', 'POST'], array_column($env->requests, 'method'));
        foreach ($env->requests as $request) {
            static::assertNotSame('DELETE', $request['method']);
        }
    }

    public function testForbiddenStopsTheWhitelistWithoutRetrying(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            new MockResponse('{"siteTrackingDomains":[]}'),
            new MockResponse('{"message":"Forbidden"}', ['http_code' => 403]),
        );

        $result = DomainWhitelister::whitelist($this->client($env), ['a.test', 'b.test']);

        static::assertSame(['forbidden', 'forbidden'], array_column($result, 'status'));
        static::assertCount(2, $env->requests, 'no further POST after a forbidden answer');
    }

    public function testRegistersMissingEventNames(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            new MockResponse('{"eventTrackingEvents":[{"name":"order_placed"}]}'),
            new MockResponse('{"eventTrackingEvent":{"name":"product_viewed"}}', ['http_code' => 201]),
        );

        $result = EventNameRegistrar::register($this->client($env), ['order_placed', 'product_viewed']);

        static::assertSame([['name' => 'order_placed', 'status' => 'registered'], ['name' => 'product_viewed', 'status' => 'added']], $result);
        static::assertSame('{"eventTrackingEvent":{"name":"product_viewed"}}', $env->requests[1]['options']['body']);
    }

    private function client(ApiTestEnvironment $env): TrackingSetupClient
    {
        $factory = new ActiveCampaignClientFactory($env->http, $env->rateLimiter, $env->cooldowns, $env->logger, $env->clock);

        return $factory->create(new ConnectionCredentials(BaseUrl::fromString(ApiTestEnvironment::URL), ApiTestEnvironment::TOKEN))->tracking();
    }
}
