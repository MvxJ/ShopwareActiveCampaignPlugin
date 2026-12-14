<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Connection\DeepData;

use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Connection\DeepData\DeepDataConnectionSynchronizer;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeepDataConnectionSynchronizer::class)]
final class DeepDataConnectionSynchronizerTest extends TestCase
{
    private const ID = '0190A1B2C3D4E5F60718293A4B5C6D7E';

    public function testCreatesConnectionWithStableExternalId(): void
    {
        $env = (new ApiTestEnvironment())->queue(ApiTestEnvironment::json(['connection' => self::connection(7)], 201));

        $id = (new DeepDataConnectionSynchronizer())->ensure($env->client(), self::ID, 'shop.example.com', 'https://shop.example.com', 'https://shop.example.com/logo.png');

        static::assertSame('7', $id);
        static::assertSame('POST', $env->requests[0]['method']);
        static::assertSame([
            'service' => 'shopware',
            'externalid' => strtolower(self::ID),
            'name' => 'shop.example.com',
            'logoUrl' => 'https://shop.example.com/logo.png',
            'linkUrl' => 'https://shop.example.com',
        ], $env->requestBody()['connection'] ?? null);
    }

    public function testAdoptsAnExistingConnection(): void
    {
        $env = (new ApiTestEnvironment())->queue(
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('error_422'), 422),
            ApiTestEnvironment::json(['connections' => [self::connection(9)], 'meta' => ['total' => '1']]),
        );

        static::assertSame('9', (new DeepDataConnectionSynchronizer())->ensure($env->client(), self::ID, 'n', 'https://shop.example.com'));
        static::assertStringContainsString('filters[externalid]=' . strtolower(self::ID), $env->requests[1]['url']);
    }

    public function testRethrowsWhenNothingCanBeAdopted(): void
    {
        $env = (new ApiTestEnvironment())->queue(
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('error_422'), 422),
            ApiTestEnvironment::json(['connections' => [], 'meta' => ['total' => '0']]),
        );

        $this->expectException(ValidationException::class);
        (new DeepDataConnectionSynchronizer())->ensure($env->client(), self::ID, 'n', 'https://shop.example.com');
    }

    /**
     * @return array<string, mixed>
     */
    private static function connection(int $id): array
    {
        return ['id' => (string) $id, 'service' => 'shopware', 'externalid' => strtolower(self::ID), 'name' => 'n', 'status' => '1', 'syncStatus' => '0'];
    }
}
