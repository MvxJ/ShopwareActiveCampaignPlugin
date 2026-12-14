<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Contact;

use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Contact\Consent\NewsletterConsent;
use Mvx\ActiveCampaign\Contact\Request\ContactRequestFactory;
use Mvx\ActiveCampaign\Contact\Writer\AbstractContactWriter;
use Mvx\ActiveCampaign\Contact\Writer\CustomerContactWriter;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use Mvx\ActiveCampaign\Tests\Unit\Contact\Tag\ContactTagWriterTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(AbstractContactWriter::class)]
#[CoversClass(ContactRequestFactory::class)]
final class ContactWriterTest extends TestCase
{
    private const ENTITY_ID = '0190a1b2c3d4e5f60718293a4b5c6d7e';

    private ApiTestEnvironment $api;

    protected function setUp(): void
    {
        $this->api = new ApiTestEnvironment();
    }

    public function testNewContactIsSyncedSubscribedAndGetsTheNoteOnce(): void
    {
        $this->api->queue(self::contact(7, 'anna@example.com'), self::contactList(), self::note(55));

        $result = $this->writer()->write($this->api->client(), $this->key(), $this->payload('anna@example.com', ['3' => ListStatus::Active], note: true), null);

        static::assertSame('7', $result->remoteId);
        static::assertSame(['POST contact/sync', 'POST contactLists', 'POST notes'], $this->calls());
        static::assertSame(['contactList' => ['list' => 3, 'contact' => 7, 'status' => 1]], $this->api->requestBody(1));
        static::assertSame(['email' => 'anna@example.com', 'lists' => ['3' => 1], 'noteId' => '55'], json_decode((string) json_encode($result->remoteRefsPatch), true));
    }

    public function testRepeatedWriteSendsOnlyChangedListsAndNoSecondNote(): void
    {
        $this->api->queue(self::contact(7, 'anna@example.com'), self::contactList());
        $state = $this->state('7', ['email' => 'anna@example.com', 'lists' => ['3' => 1], 'noteId' => '55']);

        $this->writer()->write($this->api->client(), $this->key(), $this->payload('anna@example.com', ['3' => ListStatus::Active, '4' => ListStatus::Active], note: true), $state);

        static::assertSame(['POST contact/sync', 'POST contactLists'], $this->calls());
        $contactList = $this->api->requestBody(1)['contactList'] ?? null;
        static::assertIsArray($contactList);
        static::assertSame(4, $contactList['list'] ?? null);
    }

    public function testChangedEmailUpdatesTheKnownContactInsteadOfCreatingAnother(): void
    {
        $this->api->queue(self::contact(7, 'new@example.com'));
        $state = $this->state('7', ['email' => 'old@example.com', 'lists' => ['3' => 1]]);

        $result = $this->writer()->write($this->api->client(), $this->key(), $this->payload('new@example.com', ['3' => ListStatus::Active]), $state);

        static::assertSame(['PUT contacts/7'], $this->calls());
        static::assertSame('7', $result->remoteId);
    }

    public function testDuplicateEmailMergesOurContactIntoTheOwnerOfTheAddress(): void
    {
        $this->api->queue(
            ApiTestEnvironment::json(ApiTestEnvironment::fixture('error_422'), 422),
            ApiTestEnvironment::json(['contacts' => [['id' => '9', 'email' => 'new@example.com']]]),
            ApiTestEnvironment::json(['meta' => ['success' => true]]),
            self::contact(9, 'new@example.com'),
        );
        $state = $this->state('7', ['email' => 'old@example.com', 'lists' => ['3' => 1]]);

        $result = $this->writer()->write($this->api->client(), $this->key(), $this->payload('new@example.com', ['3' => ListStatus::Active]), $state);

        // lists and notes move to the surviving contact with the merge
        static::assertSame(['PUT contacts/7', 'GET contacts', 'POST contact/merge', 'POST contact/sync'], $this->calls());
        static::assertSame(['source' => 7, 'destination' => 9], $this->api->requestBody(2));
        static::assertSame('9', $result->remoteId);
    }

    public function testContactDeletedInActiveCampaignIsCreatedAgain(): void
    {
        $this->api->queue(ApiTestEnvironment::json(['message' => 'No Result found for Subscriber with id 7'], 404), self::contact(12, 'new@example.com'));
        $state = $this->state('7', ['email' => 'old@example.com']);

        $result = $this->writer()->write($this->api->client(), $this->key(), $this->payload('new@example.com', []), $state);

        static::assertSame(['PUT contacts/7', 'POST contact/sync'], $this->calls());
        static::assertSame('12', $result->remoteId);
    }

    public function testWithdrawnConsentUnsubscribesEveryListTheContactWasOn(): void
    {
        $this->api->queue(self::contact(7, 'anna@example.com'), self::contactList(), self::contactList());
        $state = $this->state('7', ['email' => 'anna@example.com', 'lists' => ['3' => 1, '8' => 1, '9' => 2]]);

        $this->writer()->write($this->api->client(), $this->key(), $this->payload('anna@example.com', ['3' => ListStatus::Unsubscribed], NewsletterConsent::Withdrawn), $state);

        static::assertSame(['POST contact/sync', 'POST contactLists', 'POST contactLists'], $this->calls());
        static::assertSame(['list' => 3, 'contact' => 7, 'status' => 2], $this->api->requestBody(1)['contactList'] ?? null);
        static::assertSame(['list' => 8, 'contact' => 7, 'status' => 2], $this->api->requestBody(2)['contactList'] ?? null);
    }

    public function testFailedListCallFailsTheWrite(): void
    {
        $this->api->queue(self::contact(7, 'anna@example.com'))->always(ApiTestEnvironment::json(['message' => 'down'], 503));

        $this->expectException(ServerErrorException::class);
        $this->writer()->write($this->api->client(), $this->key(), $this->payload('anna@example.com', ['3' => ListStatus::Active]), null);
    }

    public function testPayloadRoundTrip(): void
    {
        $factory = new ContactRequestFactory();
        $payload = $factory->payload('anna@example.com', 'Anna', null, '+48 1', [5 => 'b', 2 => 'a'], ['10' => ListStatus::Active, '2' => ListStatus::Unsubscribed], NewsletterConsent::Granted, 'https://shop/admin');

        static::assertSame(['email' => 'anna@example.com', 'firstName' => 'Anna', 'lastName' => null, 'phone' => '+48 1', 'fieldValues' => [['field' => 2, 'value' => 'a'], ['field' => 5, 'value' => 'b']]], $payload['contact']);
        static::assertSame([['id' => '10', 'status' => 1], ['id' => '2', 'status' => 2]], $payload['lists']);

        $request = $factory->fromPayload($payload);
        static::assertSame([2 => 'a', 5 => 'b'], $request->contact->fieldValues);
        static::assertSame(ListStatus::Unsubscribed, $request->lists['2']);
        static::assertSame('https://shop/admin', $request->noteUrl);
        static::assertSame([10], $request->toBulkContact()->subscribe);
        static::assertSame([2], $request->toBulkContact()->unsubscribe);
    }

    public function testConsentOfEveryShopwareStatus(): void
    {
        static::assertSame(NewsletterConsent::Granted, NewsletterConsent::fromStatus('direct'));
        static::assertSame(NewsletterConsent::Granted, NewsletterConsent::fromStatus('optIn'));
        static::assertSame(NewsletterConsent::Withdrawn, NewsletterConsent::fromStatus('optOut'));
        static::assertSame(NewsletterConsent::None, NewsletterConsent::fromStatus('notSet'));
        static::assertSame(NewsletterConsent::None, NewsletterConsent::fromStatus('undefined'));
        static::assertSame(NewsletterConsent::None, NewsletterConsent::fromStatus(null));
    }

    private function writer(): CustomerContactWriter
    {
        return new CustomerContactWriter(new ContactRequestFactory(), ContactTagWriterTest::tagWriter(), new NullLogger());
    }

    /**
     * @param array<array-key, ListStatus> $lists
     *
     * @return array<string, mixed>
     */
    private function payload(string $email, array $lists, NewsletterConsent $consent = NewsletterConsent::Granted, bool $note = false): array
    {
        return (new ContactRequestFactory())->payload($email, 'Anna', 'Nowak', null, [], $lists, $consent, $note ? 'https://shop.test/admin#/sw/customer/detail/' . self::ENTITY_ID : null);
    }

    private function key(): SyncStateKey
    {
        return new SyncStateKey(SyncEntity::Customer, self::ENTITY_ID, '0190a1b2c3d4e5f60718293a4b5c6d7f', RemoteType::Contact);
    }

    /**
     * @param array<string, mixed> $refs
     */
    private function state(string $remoteId, array $refs): SyncStateRecord
    {
        return new SyncStateRecord('0190a1b2c3d4e5f60718293a4b5c6d70', SyncEntity::Customer, self::ENTITY_ID, '0190a1b2c3d4e5f60718293a4b5c6d7f', RemoteType::Contact, $remoteId, $refs, 'old', null, SyncStatus::Synced, 0, null, null, null, null);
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

    private static function contact(int $id, string $email): \Symfony\Component\HttpClient\Response\MockResponse
    {
        return ApiTestEnvironment::json(['contact' => ['id' => (string) $id, 'email' => $email]]);
    }

    private static function contactList(): \Symfony\Component\HttpClient\Response\MockResponse
    {
        return ApiTestEnvironment::json(['contactList' => ['id' => '1']]);
    }

    private static function note(int $id): \Symfony\Component\HttpClient\Response\MockResponse
    {
        return ApiTestEnvironment::json(['note' => ['id' => (string) $id]], 201);
    }
}
