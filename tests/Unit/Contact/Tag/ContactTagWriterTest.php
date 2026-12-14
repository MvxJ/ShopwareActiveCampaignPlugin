<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Contact\Tag;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Contact\Tag\ContactTagWriter;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagResolver;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(ContactTagWriter::class)]
#[CoversClass(TagResolver::class)]
final class ContactTagWriterTest extends TestCase
{
    private const CONNECTION_ID = '0190a1b2c3d4e5f60718293a4b5c6d7f';

    private ApiTestEnvironment $api;

    private InMemoryTagIdStore $tagIds;

    protected function setUp(): void
    {
        $this->api = new ApiTestEnvironment();
        $this->tagIds = new InMemoryTagIdStore();
        $this->tagIds->save(self::CONNECTION_ID, 9, 'shopware:vip');
    }

    public static function tagWriter(?InMemoryTagIdStore $tagIds = null, ?Connection $connection = null): ContactTagWriter
    {
        $connection ??= (new self('tagWriter'))->createStub(Connection::class);

        return new ContactTagWriter(
            new TagResolver($tagIds ?? new InMemoryTagIdStore(), new LockFactory(new InMemoryStore())),
            new SyncStateStore($connection, new Redactor()),
        );
    }

    public function testNoDifferenceSendsNothing(): void
    {
        $refs = [['n' => 'shopware:vip', 'id' => 9, 'ct' => 50, 'own' => true], ['n' => 'manual', 'id' => 3, 'ct' => 51, 'own' => false]];

        $result = $this->writer()->apply($this->api->client(), $this->key(), 7, new TagPlan(['shopware:VIP'], ['manual']), $refs);

        static::assertSame([], $this->calls());
        static::assertCount(2, $result);
    }

    public function testMissingTagIsAddedAndRecordedAsOwn(): void
    {
        $this->api->queue(self::contactTags([]), self::contactTag(50));

        $result = $this->writer()->apply($this->api->client(), $this->key(), 7, new TagPlan(['shopware:vip']), null);

        static::assertSame(['GET contacts/7/contactTags', 'POST contactTags'], $this->calls());
        static::assertSame(['contactTag' => ['contact' => 7, 'tag' => 9]], $this->api->requestBody(1));
        static::assertSame([['n' => 'shopware:vip', 'id' => 9, 'ct' => 50, 'own' => true]], $result);
    }

    public function testTagAlreadyOnTheContactIsNotOursAndNeverRemoved(): void
    {
        $this->api->queue(self::contactTags([77 => 9]));

        $result = $this->writer()->apply($this->api->client(), $this->key(), 7, new TagPlan(['shopware:vip']), null);
        static::assertSame(['GET contacts/7/contactTags'], $this->calls());
        static::assertSame([['n' => 'shopware:vip', 'id' => 9, 'ct' => 77, 'own' => false]], $result);

        // no longer wanted: forgotten, no DELETE
        $this->api->requests = [];
        $result = $this->writer()->apply($this->api->client(), $this->key(), 7, new TagPlan(), $result);
        static::assertSame([], $this->calls());
        static::assertSame([], $result);
    }

    public function testOwnTagIsRemovedWhenNoLongerWanted(): void
    {
        $this->api->queue(self::contactTags([50 => 9, 51 => 3]), ApiTestEnvironment::json([]));
        $refs = [['n' => 'shopware:vip', 'id' => 9, 'ct' => 50, 'own' => true]];

        $result = $this->writer()->apply($this->api->client(), $this->key(), 7, new TagPlan(), $refs);

        static::assertSame(['GET contacts/7/contactTags', 'DELETE contactTags/50'], $this->calls());
        static::assertSame([], $result);
    }

    public function testOwnTagRemovedManuallyIsOnlyForgotten(): void
    {
        $this->api->queue(self::contactTags([]));
        $refs = [['n' => 'shopware:vip', 'id' => 9, 'ct' => 50, 'own' => true]];

        static::assertSame([], $this->writer()->apply($this->api->client(), $this->key(), 7, new TagPlan(), $refs));
        static::assertSame(['GET contacts/7/contactTags'], $this->calls());
    }

    public function testDeletedTagIsResolvedAgain(): void
    {
        $this->api->queue(
            self::contactTags([]),
            ApiTestEnvironment::json(['message' => 'No Result found for Tag with id 9'], 404),
            ApiTestEnvironment::json(['tags' => [], 'meta' => ['total' => '0']]),
            ApiTestEnvironment::json(['tags' => [], 'meta' => ['total' => '0']]),
            ApiTestEnvironment::json(['tag' => ['id' => '12', 'tag' => 'shopware:vip', 'tagType' => 'contact']], 201),
            self::contactTag(60),
        );

        $result = $this->writer()->apply($this->api->client(), $this->key(), 7, new TagPlan(['shopware:vip']), null);

        static::assertSame(['GET contacts/7/contactTags', 'POST contactTags', 'GET tags', 'GET tags', 'POST tags', 'POST contactTags'], $this->calls());
        static::assertSame([['n' => 'shopware:vip', 'id' => 12, 'ct' => 60, 'own' => true]], $result);
        static::assertSame(12, $this->tagIds->find(self::CONNECTION_ID, 'shopware:vip'));
    }

    public function testFailureHalfWaySavesWhatWasDone(): void
    {
        $this->tagIds->save(self::CONNECTION_ID, 10, 'shopware:b2b');
        $this->api->queue(self::contactTags([]), self::contactTag(50))->always(ApiTestEnvironment::json(['message' => 'down'], 503));
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::once())->method('executeStatement')->with(
            static::stringContains('JSON_MERGE_PATCH'),
            static::callback(static fn (array $parameters): bool => $parameters['patch'] === '{"tags":[{"n":"shopware:b2b","id":10,"ct":50,"own":true}]}'),
        );

        $this->expectException(ServerErrorException::class);
        self::tagWriter($this->tagIds, $connection)->apply($this->api->client(), $this->key(), 7, new TagPlan(['shopware:b2b', 'shopware:vip']), null);
    }

    private function writer(): ContactTagWriter
    {
        return self::tagWriter($this->tagIds);
    }

    private function key(): SyncStateKey
    {
        return new SyncStateKey(SyncEntity::Customer, '0190a1b2c3d4e5f60718293a4b5c6d7e', self::CONNECTION_ID, RemoteType::Contact);
    }

    /**
     * @return list<string>
     */
    private function calls(): array
    {
        return array_map(
            static fn (array $request): string => $request['method'] . ' ' . preg_replace('#^/api/3/#', '', (string) parse_url($request['url'], \PHP_URL_PATH)),
            $this->api->requests,
        );
    }

    /**
     * @param array<int, int> $tags contactTag id => tag id
     */
    private static function contactTags(array $tags): MockResponse
    {
        return ApiTestEnvironment::json(['contactTags' => array_map(
            static fn (int $id, int $tag): array => ['id' => (string) $id, 'tag' => (string) $tag, 'contact' => '7'],
            array_keys($tags),
            array_values($tags),
        )]);
    }

    private static function contactTag(int $id): MockResponse
    {
        return ApiTestEnvironment::json(['contactTag' => ['id' => (string) $id, 'tag' => '9', 'contact' => '7']], 201);
    }
}
