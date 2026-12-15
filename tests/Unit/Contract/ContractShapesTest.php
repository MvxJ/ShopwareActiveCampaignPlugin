<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Contract;

use Mvx\ActiveCampaign\Tests\Contract\Shapes;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * The recorded fixtures and the fake ActiveCampaign of the integration tests must answer in the
 * shapes that the nightly contract test checks against the real API (tests/Contract/Shapes.php).
 */
#[CoversNothing]
final class ContractShapesTest extends TestCase
{
    private const HOST = 'contract.api-us1.com';

    private const TOKEN = 'contract-token';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fixtures(): iterable
    {
        yield 'users_me' => ['users_me.json', 'users/me'];
        yield 'settings_account' => ['settings_account.json', 'settings/account'];
        yield 'contact' => ['contact.json', 'contact'];
        yield 'contacts_page' => ['contacts_page.json', 'contacts'];
        yield 'bulk_import' => ['bulk_import.json', 'bulk_import'];
        yield 'error_422' => ['error_422.json', 'error_422'];
    }

    #[DataProvider('fixtures')]
    public function testRecordedFixtureHasTheContractShape(string $file, string $shape): void
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/../Api/Fixtures/' . $file), true, 512, \JSON_THROW_ON_ERROR);

        static::assertSame([], Shapes::violations($shape, $data));
    }

    /**
     * @return iterable<string, array{string, string, ?array<string, mixed>, string}>
     */
    public static function fakeEndpoints(): iterable
    {
        yield 'users/me' => ['GET', 'users/me', null, 'users/me'];
        yield 'settings/account' => ['GET', 'settings/account', null, 'settings/account'];
        yield 'contact sync' => ['POST', 'contact/sync', ['contact' => ['email' => 'ann@example.com']], 'contact'];
        yield 'contacts by e-mail' => ['GET', 'contacts?email=ann%40example.com', null, 'contacts'];
        yield 'bulk import' => ['POST', 'import/bulk_import', ['contacts' => [['email' => 'bob@example.com']]], 'bulk_import'];
        yield 'tag create' => ['POST', 'tags', ['tag' => ['tag' => 'vip', 'tagType' => 'contact']], 'tag'];
        yield 'tags' => ['GET', 'tags?search=vip', null, 'tags'];
        yield 'contact tag' => ['POST', 'contactTags', ['contactTag' => ['contact' => 'CONTACT_ID', 'tag' => 'TAG_ID']], 'contactTag'];
        yield 'fields' => ['GET', 'fields', null, 'fields'];
        yield 'connections' => ['GET', 'connections', null, 'connections'];
        yield 'connection create' => ['POST', 'connections', ['connection' => ['service' => 'shopware', 'externalid' => 'shop', 'name' => 'Shop']], 'connection'];
        yield 'ecom customer' => ['POST', 'ecomCustomers', ['ecomCustomer' => ['connectionid' => '100', 'externalid' => 'c1', 'email' => 'ann@example.com']], 'ecomCustomer'];
        yield 'webhooks' => ['GET', 'webhooks', null, 'webhooks'];
    }

    /**
     * @param array<string, mixed>|null $body
     */
    #[DataProvider('fakeEndpoints')]
    public function testFakeAnswersInTheContractShape(string $method, string $path, ?array $body, string $shape): void
    {
        $fake = (new FakeActiveCampaign())->account(self::HOST, self::TOKEN);
        $client = new MockHttpClient($fake->respond(...));
        // Requests that need data first (contact tag, webhooks) find it in the fake.
        $client->request('POST', 'https://' . self::HOST . '/api/3/contact/sync', ['headers' => ['Api-Token' => self::TOKEN], 'json' => ['contact' => ['email' => 'ann@example.com']]]);
        $client->request('POST', 'https://' . self::HOST . '/api/3/webhooks', ['headers' => ['Api-Token' => self::TOKEN], 'json' => ['webhook' => ['name' => 'w', 'url' => 'https://shop.example/hook', 'events' => ['subscribe'], 'sources' => ['public']]]]);

        $placeholders = ['"CONTACT_ID"' => (string) array_key_first($fake->contacts), '"TAG_ID"' => (string) $fake->createTag('existing')];

        $response = $client->request($method, 'https://' . self::HOST . '/api/3/' . $path, [
            'headers' => ['Api-Token' => self::TOKEN],
            'body' => $body === null ? '' : strtr(json_encode($body, \JSON_THROW_ON_ERROR), $placeholders),
        ]);

        static::assertLessThan(300, $response->getStatusCode(), $response->getContent(false));
        static::assertSame([], Shapes::violations($shape, json_decode($response->getContent(), true, 512, \JSON_THROW_ON_ERROR)));
    }

    public function testShapeViolationsAreReported(): void
    {
        static::assertSame(
            ['contacts: contacts.0.id is string, expected id', 'contacts: meta.total is Mvx\ActiveCampaign\Tests\Contract\Missing, expected id'],
            Shapes::violations('contacts', ['contacts' => [['id' => 'x', 'email' => 'a@example.com']]]),
        );
    }
}
