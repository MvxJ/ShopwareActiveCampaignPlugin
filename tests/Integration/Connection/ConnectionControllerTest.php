<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Connection;

use Mvx\ActiveCampaign\Admin\Controller\ConnectionController;
use Mvx\ActiveCampaign\Connection\Removal\ConnectionRemover;
use Mvx\ActiveCampaign\Connection\Write\ConnectionWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acceptance criteria 2 (invalid key blocks the save), 3 (key encrypted and masked) and
 * 4 (deleting removes the DeepData connection in ActiveCampaign).
 */
#[CoversClass(ConnectionController::class)]
#[CoversClass(ConnectionWriter::class)]
#[CoversClass(ConnectionRemover::class)]
final class ConnectionControllerTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;

    private const HOST = 'shop.api-us1.com';
    private const TOKEN = 'ac-token-0123456789abcdefWXYZ';

    private FakeActiveCampaign $activeCampaign;

    protected function setUp(): void
    {
        $this->activeCampaign = FakeActiveCampaign::install(static::getContainer())->account(self::HOST, self::TOKEN);
    }

    public function testInvalidApiKeyBlocksTheSave(): void
    {
        $response = $this->post(['name' => 'Shop', 'apiUrl' => 'https://' . self::HOST, 'apiKey' => 'wrong-token']);

        static::assertSame(Response::HTTP_BAD_REQUEST, $response['status']);
        static::assertSame('MVX_ACTIVE_CAMPAIGN__INVALID_API_KEY', self::errorCode($response));
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_connection`'));
    }

    public function testApplicationUrlIsRejected(): void
    {
        $response = $this->post(['name' => 'Shop', 'apiUrl' => 'https://shop.activehosted.com', 'apiKey' => self::TOKEN]);

        static::assertSame(Response::HTTP_BAD_REQUEST, $response['status']);
        static::assertSame('MVX_ACTIVE_CAMPAIGN__INVALID_API_URL', self::errorCode($response));
        static::assertSame([], $this->activeCampaign->requests);
    }

    public function testUnreachableAccountBlocksTheSave(): void
    {
        $this->activeCampaign->override('GET', 'users/me', FakeActiveCampaign::json(['message' => 'down'], 503));

        $response = $this->post(['name' => 'Shop', 'apiUrl' => 'https://' . self::HOST, 'apiKey' => self::TOKEN]);

        static::assertSame('MVX_ACTIVE_CAMPAIGN__ACCOUNT_UNREACHABLE', self::errorCode($response));
    }

    public function testSaveEncryptsTheKeyAndCreatesTheDeepDataConnection(): void
    {
        $salesChannelId = $this->salesChannelWithDomain();
        $response = $this->post([
            'name' => 'Shop',
            'apiUrl' => 'https://' . self::HOST . '/api/3',
            'apiKey' => self::TOKEN,
            'salesChannelIds' => [$salesChannelId],
            'moduleToggles' => ['deepData' => true],
        ]);

        static::assertSame(Response::HTTP_OK, $response['status'], json_encode($response['body'], \JSON_THROW_ON_ERROR));
        static::assertSame('ok', $response['body']['status']);
        static::assertSame('WXYZ', $response['body']['apiKeyHint']);
        static::assertSame([], $response['body']['warnings']);

        $id = $response['body']['id'];
        static::assertIsString($id);
        $row = $this->connectionRow($id);
        static::assertSame('https://' . self::HOST, $row['api_url']);
        static::assertSame('100', $row['deep_data_connection_id']);
        static::assertIsString($row['api_key_ciphertext']);
        static::assertStringStartsWith('v1:', $row['api_key_ciphertext']);
        static::assertStringNotContainsString(self::TOKEN, $row['api_key_ciphertext']);

        $created = array_values(array_filter($this->activeCampaign->requests, static fn (array $r): bool => $r['method'] === 'POST'));
        static::assertCount(1, $created);
        $payload = json_decode((string) $created[0]['body'], true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($payload);
        static::assertIsArray($payload['connection']);
        static::assertSame('shopware', $payload['connection']['service']);
        static::assertSame($id, $payload['connection']['externalid']);
    }

    public function testApiKeyIsNeverReturnedByTheAdminApi(): void
    {
        $id = $this->createConnection();
        $ciphertext = $this->connectionRow($id)['api_key_ciphertext'];
        static::assertIsString($ciphertext);

        $responses = [
            $this->request('GET', '/api/activecampaign-connection/' . $id),
            $this->request('POST', '/api/search/activecampaign-connection', ['associations' => ['salesChannels' => []], 'total-count-mode' => 1]),
            $this->request('POST', '/api/search/activecampaign-connection', ['includes' => ['activecampaign_connection' => ['id', 'apiKeyCiphertext', 'apiKey', 'apiKeyHint']]]),
        ];

        foreach ($responses as $response) {
            static::assertSame(Response::HTTP_OK, $response['status']);
            static::assertStringNotContainsString(self::TOKEN, $response['raw']);
            static::assertStringNotContainsString($ciphertext, $response['raw']);
            static::assertStringNotContainsString('Ciphertext', $response['raw']);
            static::assertStringContainsString('WXYZ', $response['raw']);
        }

        $this->request('PATCH', '/api/activecampaign-connection/' . $id, ['apiKeyCiphertext' => 'v1:forged', 'apiKeyHint' => 'abcd']);
        static::assertSame($ciphertext, $this->connectionRow($id)['api_key_ciphertext']);
        static::assertSame('WXYZ', $this->connectionRow($id)['api_key_hint']);
    }

    public function testUpdateWithoutKeyKeepsItAndDoesNotCallActiveCampaign(): void
    {
        $id = $this->createConnection();
        $ciphertext = $this->connectionRow($id)['api_key_ciphertext'];
        $this->activeCampaign->requests = [];
        $this->activeCampaign->override('GET', 'users/me', FakeActiveCampaign::json(['message' => 'down'], 503));

        $response = $this->post(['id' => $id, 'name' => 'Renamed', 'active' => false, 'apiUrl' => 'https://' . self::HOST]);

        static::assertSame(Response::HTTP_OK, $response['status']);
        static::assertSame([], $this->activeCampaign->requests);
        $row = $this->connectionRow($id);
        static::assertSame('Renamed', $row['name']);
        static::assertEquals(0, $row['active']);
        static::assertSame($ciphertext, $row['api_key_ciphertext']);
    }

    public function testSalesChannelOfAnotherConnectionIsRejected(): void
    {
        $salesChannelId = $this->salesChannelWithDomain();
        $this->createConnection([$salesChannelId]);

        $response = $this->post(['name' => 'Second', 'apiUrl' => 'https://' . self::HOST, 'apiKey' => self::TOKEN, 'salesChannelIds' => [$salesChannelId]]);

        static::assertSame('MVX_ACTIVE_CAMPAIGN__SALES_CHANNEL_ALREADY_ASSIGNED', self::errorCode($response));
    }

    public function testDeleteRemovesTheDeepDataConnectionInActiveCampaign(): void
    {
        $id = $this->createConnection([$this->salesChannelWithDomain()], ['deepData' => true]);
        $this->activeCampaign->requests = [];

        $response = $this->request('DELETE', '/api/_action/mvx-active-campaign/connection/' . $id, ['removeRemoteData' => true]);

        static::assertSame(Response::HTTP_OK, $response['status'], $response['raw']);
        // the webhook cleanup lists the account's webhooks and finds none of the connection
        static::assertSame([['method' => 'DELETE', 'path' => 'connections/100'], ['method' => 'GET', 'path' => 'webhooks']], array_map(
            static fn (array $r): array => ['method' => $r['method'], 'path' => $r['path']],
            $this->activeCampaign->requests,
        ));
        static::assertFalse($this->connectionExists($id));
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = ?', [Uuid::fromHexToBytes($id)]));
    }

    public function testFailedRemoteCleanupKeepsTheConnectionUnlessForced(): void
    {
        $id = $this->createConnection([$this->salesChannelWithDomain()], ['deepData' => true]);
        $this->activeCampaign->override('DELETE', 'connections/100', FakeActiveCampaign::json(['message' => 'nope'], 400));

        $response = $this->request('DELETE', '/api/_action/mvx-active-campaign/connection/' . $id, ['removeRemoteData' => true]);
        static::assertSame(Response::HTTP_CONFLICT, $response['status']);
        static::assertSame('MVX_ACTIVE_CAMPAIGN__REMOTE_CLEANUP_FAILED', self::errorCode($response));
        static::assertTrue($this->connectionExists($id));

        $response = $this->request('DELETE', '/api/_action/mvx-active-campaign/connection/' . $id, ['removeRemoteData' => true, 'force' => true]);
        static::assertSame(Response::HTTP_OK, $response['status']);
        static::assertFalse($this->connectionExists($id));
    }

    public function testViewerCannotSaveOrDelete(): void
    {
        $id = $this->createConnection();
        $this->authorizeBrowser($this->getBrowser(), [], ['activecampaign_connection:read']);

        static::assertSame(Response::HTTP_FORBIDDEN, $this->post(['name' => 'Shop', 'apiUrl' => 'https://' . self::HOST, 'apiKey' => self::TOKEN])['status']);
        static::assertSame(Response::HTTP_FORBIDDEN, $this->request('DELETE', '/api/_action/mvx-active-campaign/connection/' . $id)['status']);
        static::assertTrue($this->connectionExists($id));
    }

    public function testEditorWithoutCreatePrivilegeCannotCreate(): void
    {
        $this->authorizeBrowser($this->getBrowser(), [], ['activecampaign_connection:read', 'activecampaign_connection:update']);

        $response = $this->post(['name' => 'Shop', 'apiUrl' => 'https://' . self::HOST, 'apiKey' => self::TOKEN]);

        static::assertSame(Response::HTTP_FORBIDDEN, $response['status']);
        static::assertSame('MVX_ACTIVE_CAMPAIGN__PERMISSION_DENIED', self::errorCode($response));
    }

    /**
     * @param list<string> $salesChannelIds
     * @param array<string, bool> $moduleToggles
     */
    private function createConnection(array $salesChannelIds = [], array $moduleToggles = []): string
    {
        return $this->saveConnection([
            'apiUrl' => 'https://' . self::HOST,
            'apiKey' => self::TOKEN,
            'salesChannelIds' => $salesChannelIds,
            'moduleToggles' => $moduleToggles,
        ]);
    }

    private function salesChannelWithDomain(): string
    {
        $id = $this->db()->fetchOne('SELECT LOWER(HEX(`sales_channel_id`)) FROM `sales_channel_domain` ORDER BY `created_at` LIMIT 1');
        static::assertIsString($id);

        return $id;
    }

    /**
     * @param array{status: int, body: array<mixed>, raw: string} $response
     */
    private static function errorCode(array $response): ?string
    {
        $errors = $response['body']['errors'] ?? null;
        $code = \is_array($errors) && \is_array($errors[0] ?? null) ? ($errors[0]['code'] ?? null) : null;

        return \is_string($code) ? $code : null;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{status: int, body: array<mixed>, raw: string}
     */
    private function post(array $data): array
    {
        return $this->request('POST', '/api/_action/mvx-active-campaign/connection', $data);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{status: int, body: array<mixed>, raw: string}
     */
    private function request(string $method, string $uri, array $data = []): array
    {
        $browser = $this->getBrowser();
        $browser->request($method, $uri, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data, \JSON_THROW_ON_ERROR));
        $raw = (string) $browser->getResponse()->getContent();
        $body = json_decode($raw === '' ? '[]' : $raw, true);

        return ['status' => $browser->getResponse()->getStatusCode(), 'body' => \is_array($body) ? $body : [], 'raw' => $raw];
    }
}
