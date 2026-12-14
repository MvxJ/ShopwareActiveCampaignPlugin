<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\Resource;

use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Resource\Crud\CrudResource;
use Mvx\ActiveCampaign\Api\Resource\Crud\CrudResourceType;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CrudResource::class)]
#[CoversClass(CrudResourceType::class)]
final class CrudResourceTest extends TestCase
{
    /**
     * @return iterable<string, array{CrudResourceType, string}>
     */
    public static function types(): iterable
    {
        $accessors = [
            'Deals' => 'deals', 'Pipelines' => 'pipelines', 'Stages' => 'stages', 'Accounts' => 'crmAccounts',
            'Notes' => 'notes', 'Tasks' => 'tasks', 'Automations' => 'automations', 'Forms' => 'forms',
            'Campaigns' => 'campaigns', 'Segments' => 'segments', 'Scores' => 'scores', 'Goals' => 'goals',
            'Conversions' => 'conversions', 'AccountContacts' => 'accountContacts', 'TaskTypes' => 'taskTypes',
            'DealFields' => 'dealFields', 'AccountFields' => 'accountFields',
        ];

        foreach (CrudResourceType::cases() as $type) {
            yield $type->name => [$type, $accessors[$type->name]];
        }
    }

    #[DataProvider('types')]
    public function testOperations(CrudResourceType $type, string $accessor): void
    {
        $env = new ApiTestEnvironment();
        $item = ['id' => '7', 'title' => 'Item'];
        $env->queue(
            ApiTestEnvironment::json([$type->collectionKey() => [$item], 'meta' => ['total' => '1']]),
            ApiTestEnvironment::json([$type->singularKey() => $item]),
            ApiTestEnvironment::json([$type->singularKey() => $item], 201),
            ApiTestEnvironment::json([$type->singularKey() => $item]),
            ApiTestEnvironment::json(''),
        );

        $resource = $env->client()->{$accessor}();
        static::assertInstanceOf(CrudResource::class, $resource);
        static::assertSame($type, $resource->type());

        static::assertSame([$item], iterator_to_array($resource->iterate(), false));
        static::assertSame($item, $resource->get(7));
        static::assertSame($item, $resource->create(['title' => 'Item']));
        static::assertSame($item, $resource->update(7, ['title' => 'Item']));
        $resource->delete(7);

        $base = ApiTestEnvironment::URL . '/api/3/' . $type->path();
        static::assertSame(
            [['GET', $base . '?limit=100&offset=0'], ['GET', $base . '/7'], ['POST', $base], ['PUT', $base . '/7'], ['DELETE', $base . '/7']],
            array_map(static fn (array $request): array => [$request['method'], $request['url']], $env->requests),
        );
        static::assertSame([$type->singularKey() => ['title' => 'Item']], $env->requestBody(2));
    }

    #[DataProvider('types')]
    public function testErrors(CrudResourceType $type): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            ApiTestEnvironment::json('', 404),
            ApiTestEnvironment::json('', 429, ['Retry-After' => '10']),
        );
        $resource = $env->client()->resource($type);

        try {
            $resource->get(1);
            static::fail('Expected NotFoundException');
        } catch (NotFoundException) {
        }

        try {
            $resource->create(['title' => 'x']);
            static::fail('Expected RateLimitedException');
        } catch (RateLimitedException $e) {
            static::assertSame(10, $e->retryAfterSeconds());
        }

        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json('', 500));
        $this->expectException(ServerErrorException::class);
        $env->client()->resource($type)->list();
    }
}
