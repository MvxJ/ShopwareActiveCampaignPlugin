<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Connection;

use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Fake ActiveCampaign behind the MockHttpClient of the test environment (services_test.php).
 * Every account (API host) accepts exactly one token; requests are recorded.
 */
final class FakeActiveCampaign
{
    /** @var list<array{method: string, host: string, path: string, token: ?string, body: ?string}> */
    public array $requests = [];

    /** @var array<string, string> host => token */
    private array $accounts = [];

    /** @var array<string, MockResponse> "METHOD path" => response */
    private array $overrides = [];

    private int $nextConnectionId = 100;

    /** @var array<int, string> contacts of every account: id => e-mail address */
    public array $contacts = [];

    /** @var array<string, true> e-mail addresses that a bulk import reports as failed */
    public array $failingImportEmails = [];

    /** @var array<string, list<string>> batch id => failed e-mail addresses */
    private array $batches = [];

    private int $nextId = 1000;

    public static function install(ContainerInterface $container): self
    {
        $client = $container->get('mvx_active_campaign.http_client');
        if (!$client instanceof MockHttpClient) {
            throw new \LogicException('The test environment must use a MockHttpClient for ActiveCampaign.');
        }

        $fake = new self();
        $client->setResponseFactory($fake->respond(...));

        return $fake;
    }

    public function account(string $host, string $token): self
    {
        $this->accounts[$host] = $token;

        return $this;
    }

    public function override(string $method, string $path, MockResponse $response): self
    {
        $this->overrides[$method . ' ' . $path] = $response;

        return $this;
    }

    /**
     * @return list<array{method: string, host: string, path: string, token: ?string, body: ?string}>
     */
    public function requestsTo(string $host): array
    {
        return array_values(array_filter($this->requests, static fn (array $request): bool => $request['host'] === $host));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function respond(string $method, string $url, array $options): MockResponse
    {
        $host = (string) parse_url($url, \PHP_URL_HOST);
        $path = (string) preg_replace('#^/api/3/#', '', (string) parse_url($url, \PHP_URL_PATH));
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $headers = \is_array($options['normalized_headers'] ?? null) ? $options['normalized_headers'] : [];
        $header = \is_array($headers['api-token'] ?? null) ? ($headers['api-token'][0] ?? null) : null;
        $token = \is_string($header) ? trim(substr($header, \strlen('Api-Token:'))) : null;
        $body = isset($options['body']) && \is_string($options['body']) ? $options['body'] : null;

        $this->requests[] = ['method' => $method, 'host' => $host, 'path' => $path, 'token' => $token, 'body' => $body];

        if (isset($this->overrides[$method . ' ' . $path])) {
            return clone $this->overrides[$method . ' ' . $path];
        }

        if (!isset($this->accounts[$host]) || $this->accounts[$host] !== $token) {
            return self::json(['message' => 'You are not authorized to access this resource'], 403);
        }

        return match (true) {
            $method === 'GET' && $path === 'users/me' => self::json(['user' => ['id' => '1', 'username' => 'admin', 'email' => 'admin@' . $host]]),
            $method === 'GET' && $path === 'settings/account' => self::json(['account' => ['account' => 'shop.activehosted.com', 'name' => 'Account ' . $host]]),
            $method === 'GET' && $path === 'connections' => self::json(['connections' => [], 'meta' => ['total' => '0']]),
            $method === 'GET' && $path === 'customObjects/schemas' => self::json(['schemas' => [], 'meta' => ['total' => 0]]),
            $method === 'POST' && $path === 'connections' => $this->createdConnection($body),
            $method === 'DELETE' && str_starts_with($path, 'connections/') => self::json([]),
            default => $this->contactEndpoint($method, $path, $query, self::decode($body)),
        };
    }

    /**
     * Contacts, lists, notes, merge and bulk import of a minimal contact store (one per fake).
     *
     * @param array<mixed> $query
     * @param array<mixed> $body
     */
    private function contactEndpoint(string $method, string $path, array $query, array $body): MockResponse
    {
        $contact = \is_array($body['contact'] ?? null) ? $body['contact'] : [];
        $email = \is_string($contact['email'] ?? null) ? $contact['email'] : null;
        $id = preg_match('#^contacts/(\d+)$#', $path, $match) === 1 ? (int) $match[1] : null;

        return match (true) {
            $method === 'POST' && $path === 'contact/sync' && $email !== null => self::json(['contact' => ['id' => (string) $this->upsert($email), 'email' => $email]]),
            $method === 'PUT' && $id !== null => $this->updateContact($id, $email),
            $method === 'DELETE' && $id !== null => isset($this->contacts[$id]) ? $this->deleteContact($id) : self::json(['message' => 'No Result found'], 404),
            $method === 'GET' && $path === 'contacts' => self::json(['contacts' => $this->findContacts($query['email'] ?? null), 'meta' => ['total' => '0']]),
            $method === 'POST' && $path === 'contactLists' => self::json(['contactList' => ['id' => (string) $this->nextId++] + (\is_array($body['contactList'] ?? null) ? $body['contactList'] : [])]),
            $method === 'POST' && $path === 'notes' => self::json(['note' => ['id' => (string) $this->nextId++]], 201),
            $method === 'POST' && $path === 'contact/merge' => $this->merge($body),
            $method === 'POST' && $path === 'import/bulk_import' => $this->bulkImport($body),
            $method === 'GET' && $path === 'import/info' => self::json([
                'status' => 'completed',
                'success' => [],
                'failure' => $this->batches[\is_string($query['batchId'] ?? null) ? $query['batchId'] : ''] ?? [],
            ]),
            default => self::json(['message' => 'No Result found'], 404),
        };
    }

    /**
     * @param array<mixed> $body
     */
    public static function json(array $body, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), [
            'http_code' => $status,
            'response_headers' => ['content-type' => 'application/json'],
        ]);
    }

    /**
     * @return array<mixed>
     */
    private static function decode(?string $body): array
    {
        $data = $body === null ? null : json_decode($body, true);

        return \is_array($data) ? $data : [];
    }

    private function upsert(string $email): int
    {
        $id = array_search($email, $this->contacts, true);
        if (\is_int($id)) {
            return $id;
        }
        $id = $this->nextId++;
        $this->contacts[$id] = $email;

        return $id;
    }

    private function updateContact(int $id, ?string $email): MockResponse
    {
        if (!isset($this->contacts[$id])) {
            return self::json(['message' => 'No Result found for Subscriber with id ' . $id], 404);
        }
        if ($email !== null) {
            $owner = array_search($email, $this->contacts, true);
            if (\is_int($owner) && $owner !== $id) {
                return self::json(['errors' => [['title' => 'Email address ' . $email . ' already exists in the system', 'code' => 'duplicate']]], 422);
            }
            $this->contacts[$id] = $email;
        }

        return self::json(['contact' => ['id' => (string) $id, 'email' => $this->contacts[$id]]]);
    }

    private function deleteContact(int $id): MockResponse
    {
        unset($this->contacts[$id]);

        return self::json([]);
    }

    /**
     * @return list<array<string, string>>
     */
    private function findContacts(mixed $email): array
    {
        $id = \is_string($email) ? array_search($email, $this->contacts, true) : false;

        return \is_int($id) ? [['id' => (string) $id, 'email' => $this->contacts[$id]]] : [];
    }

    /**
     * @param array<mixed> $body
     */
    private function merge(array $body): MockResponse
    {
        $source = \is_int($body['source'] ?? null) ? $body['source'] : 0;
        if (!isset($this->contacts[$source])) {
            return self::json(['message' => 'No Result found'], 404);
        }
        unset($this->contacts[$source]);

        return self::json(['meta' => ['success' => true]]);
    }

    /**
     * @param array<mixed> $body
     */
    private function bulkImport(array $body): MockResponse
    {
        $failed = [];
        $contacts = \is_array($body['contacts'] ?? null) ? $body['contacts'] : [];
        foreach ($contacts as $contact) {
            $email = \is_array($contact) && \is_string($contact['email'] ?? null) ? $contact['email'] : '';
            if (isset($this->failingImportEmails[$email])) {
                $failed[] = $email;
            } else {
                $this->upsert($email);
            }
        }
        $batchId = 'batch-' . $this->nextId++;
        $this->batches[$batchId] = $failed;

        return self::json(['success' => 1, 'queued_contacts' => \count($contacts), 'batchId' => $batchId, 'message' => 'Contact import queued']);
    }

    private function createdConnection(?string $body): MockResponse
    {
        $data = json_decode((string) $body, true);
        $connection = \is_array($data) && \is_array($data['connection'] ?? null) ? $data['connection'] : [];

        return self::json(['connection' => $connection + ['id' => (string) $this->nextConnectionId++, 'status' => 1, 'syncStatus' => 0]], 201);
    }
}
