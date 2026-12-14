<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api;

use Mvx\ActiveCampaign\Api\BaseUrl;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\Exception\InvalidCredentialsConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BaseUrl::class)]
#[CoversClass(ConnectionCredentials::class)]
final class BaseUrlTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validUrls(): iterable
    {
        yield 'plain' => ['https://example.api-us1.com', 'https://example.api-us1.com/api/3/contacts'];
        yield 'with api path' => ['https://example.api-us1.com/api/3/', 'https://example.api-us1.com/api/3/contacts'];
        yield 'upper case and spaces' => ['  HTTPS://Example.API-us1.com/  ', 'https://example.api-us1.com/api/3/contacts'];
        yield 'custom port' => ['https://example.api-us1.com:8443', 'https://example.api-us1.com:8443/api/3/contacts'];
    }

    #[DataProvider('validUrls')]
    public function testNormalisesUrl(string $input, string $expected): void
    {
        $url = BaseUrl::fromString($input);

        static::assertSame($expected, $url->restUrl('/contacts'));
        static::assertSame('https://example.api-us1.com/api/3/ecom/graphql', BaseUrl::fromString('https://example.api-us1.com')->graphQlUrl());
    }

    public function testAccountKeyIsTheHost(): void
    {
        static::assertSame('example.api-us1.com', BaseUrl::fromString('https://EXAMPLE.api-us1.com/api/3')->accountKey());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidUrls(): iterable
    {
        yield 'http' => ['http://example.api-us1.com', 'https'];
        yield 'relative' => ['example.api-us1.com', 'absolute'];
        yield 'application url' => ['https://example.activehosted.com', 'Settings > Developer'];
        yield 'ip' => ['https://127.0.0.1', 'host name'];
        yield 'localhost' => ['https://localhost', 'host name'];
        yield 'credentials' => ['https://user:pass@example.api-us1.com', 'credentials'];
    }

    #[DataProvider('invalidUrls')]
    public function testRejectsInvalidUrl(string $input, string $messagePart): void
    {
        $this->expectException(InvalidCredentialsConfigurationException::class);
        $this->expectExceptionMessage($messagePart);

        BaseUrl::fromString($input);
    }

    public function testCredentialsHideTheToken(): void
    {
        $credentials = ConnectionCredentials::fromStrings('https://example.api-us1.com', ' token-value ', 'conn-1');

        static::assertSame('token-value', $credentials->apiToken);
        static::assertStringNotContainsString('token-value', print_r($credentials, true));
        static::assertStringNotContainsString('token-value', var_export($credentials->__debugInfo(), true));
    }

    public function testEmptyTokenIsRejected(): void
    {
        $this->expectException(InvalidCredentialsConfigurationException::class);

        ConnectionCredentials::fromStrings('https://example.api-us1.com', '  ');
    }
}
