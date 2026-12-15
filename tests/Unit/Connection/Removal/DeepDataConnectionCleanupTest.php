<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Connection\Removal;

use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Http\RetryPolicy;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Connection\Removal\DeepDataConnectionCleanup;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeepDataConnectionCleanup::class)]
final class DeepDataConnectionCleanupTest extends TestCase
{
    public function testDeletesTheDeepDataConnection(): void
    {
        $env = (new ApiTestEnvironment())->queue(ApiTestEnvironment::json([]));

        static::assertTrue((new DeepDataConnectionCleanup())->cleanUp(self::connection('42'), $env->client()));
        static::assertSame('DELETE', $env->requests[0]['method']);
        static::assertStringEndsWith('/api/3/connections/42', $env->requests[0]['url']);
    }

    public function testAlreadyDeletedConnectionCountsAsDone(): void
    {
        $env = (new ApiTestEnvironment())->queue(ApiTestEnvironment::json(['message' => 'No Result found'], 404));

        static::assertFalse((new DeepDataConnectionCleanup())->cleanUp(self::connection('42'), $env->client()));
    }

    public function testWithoutDeepDataConnectionNothingIsCalled(): void
    {
        $env = new ApiTestEnvironment();

        static::assertFalse((new DeepDataConnectionCleanup())->cleanUp(self::connection(null), $env->client()));
        static::assertSame([], $env->requests);
    }

    public function testAnAdoptedConnectionOfAnotherIntegrationIsNeverDeleted(): void
    {
        $env = new ApiTestEnvironment();
        $connection = self::connection('42');
        $connection->assign(['deepDataAdopted' => true]);

        static::assertFalse((new DeepDataConnectionCleanup())->cleanUp($connection, $env->client()));
        static::assertSame([], $env->requests);
    }

    public function testServerErrorsAreReported(): void
    {
        $env = (new ApiTestEnvironment())->always(ApiTestEnvironment::json([], 500));

        $this->expectException(ServerErrorException::class);
        (new DeepDataConnectionCleanup())->cleanUp(self::connection('42'), $env->factory(new RetryPolicy(maxAttempts: 1))->create($env->credentials()));
    }

    private static function connection(?string $deepDataConnectionId): ConnectionEntity
    {
        $connection = new ConnectionEntity();
        $connection->assign(['deepDataConnectionId' => $deepDataConnectionId]);

        return $connection;
    }
}
