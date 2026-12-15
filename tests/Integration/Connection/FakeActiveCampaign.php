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

    /** @var array<int, array<int, int>> list statuses of contacts: contact id => list id => status (1 active, 2 unsubscribed) */
    public array $contactListStatus = [];

    /** @var array<int, array<string, mixed>> DeepData connections of other integrations: id => connection (GET connections) */
    public array $ecomConnections = [];

    /** @var array<int, array<int, string>> custom field values: contact id => field id => value */
    public array $fieldValues = [];

    /** @var array<int, string> tags of every account: id => name */
    public array $tags = [];

    /** @var array<int, array{contact: int, tag: int}> contactTag id => contact and tag */
    public array $contactTags = [];

    /** @var array<int, array{title: string, type: string, perstag: string, options: array<string, string>, lists: list<int>}> custom fields of every account */
    public array $fields = [];

    /** @var array<int, array<string, mixed>> e-commerce customers of every account: id => ecomCustomer */
    public array $ecomCustomers = [];

    /** @var array<int, array<string, mixed>> e-commerce orders and carts of every account: id => ecomOrder (merged on PUT) */
    public array $ecomOrders = [];

    /** @var array<string, array<string, mixed>> catalog products of every account: "legacyConnectionId:storePrimaryId" => ProductInput (merged) */
    public array $products = [];

    /** @var list<array<string, string>> forms posted to the event tracking endpoint (trackcmp.net) */
    public array $trackedEvents = [];

    /** @var list<string> site tracking whitelist of every account */
    public array $siteTrackingDomains = [];

    /** @var list<string> registered event names of every account */
    public array $eventNames = [];

    /** @var array<string, bool> site and event tracking switches of every account */
    public array $trackingEnabled = [];

    /** @var array<int, array<mixed>> webhooks of every account: id => webhook (with headers) */
    public array $webhooks = [];

    private const CRM_RESOURCES = [
        'deals' => 'deal', 'dealGroups' => 'dealGroup', 'dealStages' => 'dealStage', 'accounts' => 'account',
        'accountContacts' => 'accountContact', 'notes' => 'note', 'dealTasks' => 'dealTask', 'dealTasktypes' => 'dealTasktype',
        'dealCustomFieldMeta' => 'dealCustomFieldMetum', 'accountCustomFieldMeta' => 'accountCustomFieldMetum',
    ];

    /** @var array<string, array<mixed>> custom object schemas of every account: id => schema */
    public array $schemas = [];

    /** @var array<string, array<string, array<mixed>>> custom object records: schema id => external id => record */
    public array $customObjectRecords = [];

    /** @var array<string, array<int, array<mixed>>> CRM objects of every account: resource => id => attributes */
    public array $crm = ['dealTasktypes' => [1 => ['title' => 'Call']]];

    /** @var int number of GraphQL requests so far */
    public int $graphQlCalls = 0;

    /** @var (\Closure(int, list<array<string, mixed>>): ?MockResponse)|null answers GraphQL request n instead of the fake (e.g. 429) */
    public ?\Closure $graphQlFault = null;

    /** @var bool answer 429 (and count a violation) when an account gets more than 5 requests within one second */
    public bool $strictRateLimit = false;

    /** @var list<string> "time host path" of every request that broke the rate limit */
    public array $rateLimitViolations = [];

    /** @var array<string, list<float>> request times of the last second per host (strict mode) */
    private array $recentRequests = [];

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

        if ($this->strictRateLimit && $host !== 'trackcmp.net' && !$this->withinRateLimit($host, $path)) {
            return new MockResponse('{"message":"Too Many Requests"}', ['http_code' => 429, 'response_headers' => ['retry-after' => '1']]);
        }

        if ($host === 'trackcmp.net') {
            parse_str((string) $body, $form);
            $fields = [];
            foreach ($form as $key => $value) {
                $fields[(string) $key] = \is_string($value) ? $value : '';
            }
            $this->trackedEvents[] = $fields;

            return self::json(['success' => 1, 'message' => 'Event spawned']);
        }

        if (!isset($this->accounts[$host]) || $this->accounts[$host] !== $token) {
            return self::json(['message' => 'You are not authorized to access this resource'], 403);
        }

        return match (true) {
            $method === 'GET' && $path === 'users/me' => self::json(['user' => ['id' => '1', 'username' => 'admin', 'email' => 'admin@' . $host]]),
            $method === 'GET' && $path === 'settings/account' => self::json(['account' => ['account' => 'shop.activehosted.com', 'name' => 'Account ' . $host]]),
            $method === 'GET' && $path === 'connections' => $this->listConnections($query),
            str_starts_with($path, 'customObjects/') => $this->customObjectEndpoint($method, $path, self::decode($body)),
            $method === 'POST' && $path === 'connections' => $this->createdConnection($body),
            $method === 'DELETE' && str_starts_with($path, 'connections/') => self::json([]),
            $method === 'POST' && $path === 'ecom/graphql' => $this->graphQl(self::decode($body)),
            str_starts_with($path, 'ecomCustomers') || str_starts_with($path, 'ecomOrders') => $this->ecomEndpoint($method, $path, $query, self::decode($body)),
            $path === 'webhooks' || str_starts_with($path, 'webhooks/') => $this->webhookEndpoint($method, $path, self::decode($body)),
            str_starts_with($path, 'field') => $this->fieldEndpoint($method, $path, self::decode($body)),
            \in_array($path, ['siteTracking', 'siteTracking/code', 'siteTrackingDomains', 'eventTracking', 'eventTrackingEvents'], true) => $this->trackingEndpoint($method, $path, self::decode($body)),
            str_starts_with($path, 'tags') || str_starts_with($path, 'contactTags') || preg_match('#^contacts/\d+/contactTags$#', $path) === 1 => $this->tagEndpoint($method, $path, $query, self::decode($body)),
            preg_match('#^(' . implode('|', array_keys(self::CRM_RESOURCES)) . ')(?:/(\d+))?$#', $path, $crm) === 1 => $this->crmEndpoint($method, $crm[1], isset($crm[2]) ? (int) $crm[2] : null, $query, self::decode($body)),
            default => $this->contactEndpoint($method, $path, $query, self::decode($body)),
        };
    }

    /**
     * Custom object schemas (create, read, full replace) and records (upsert by external id, delete
     * by external id). Records of an unknown schema answer 404.
     *
     * @param array<mixed> $body
     */
    private function customObjectEndpoint(string $method, string $path, array $body): MockResponse
    {
        $schema = \is_array($body['schema'] ?? null) ? $body['schema'] : [];
        if ($path === 'customObjects/schemas') {
            if ($method === 'GET') {
                return self::json(['schemas' => array_values($this->schemas), 'meta' => ['total' => \count($this->schemas)]]);
            }
            $id = 'schema-' . ++$this->nextId;
            $this->schemas[$id] = ['id' => $id, 'visibility' => 'private'] + $schema;

            return self::json(['schema' => $this->schemas[$id]], 201);
        }
        if (preg_match('#^customObjects/schemas/([^/]+)$#', $path, $match) === 1) {
            $id = $match[1];
            if (!isset($this->schemas[$id])) {
                return self::json(['message' => 'No Result found for Schema'], 404);
            }
            if ($method === 'PUT') {
                $this->schemas[$id] = ['id' => $id, 'visibility' => 'private'] + $schema;
            }

            return self::json(['schema' => $this->schemas[$id]]);
        }
        if (preg_match('#^customObjects/records/([^/]+)(?:/external/([^/]+))?$#', $path, $match) === 1) {
            $schemaId = $match[1];
            if (!isset($this->schemas[$schemaId])) {
                return self::json(['message' => 'No Result found for Schema'], 404);
            }
            $externalId = $match[2] ?? null;
            if ($method === 'DELETE' && $externalId !== null) {
                if (!isset($this->customObjectRecords[$schemaId][$externalId])) {
                    return self::json(['message' => 'No Result found for Record'], 404);
                }
                unset($this->customObjectRecords[$schemaId][$externalId]);

                return self::json([], 202);
            }
            $record = \is_array($body['record'] ?? null) ? $body['record'] : [];
            $externalId = \is_string($record['externalId'] ?? null) ? $record['externalId'] : '';
            $existing = $this->customObjectRecords[$schemaId][$externalId]['id'] ?? 'record-' . ++$this->nextId;
            $this->customObjectRecords[$schemaId][$externalId] = ['id' => $existing] + $record;

            return self::json(['record' => $this->customObjectRecords[$schemaId][$externalId]], 201);
        }

        return self::json(['message' => 'Not found'], 404);
    }

    /**
     * CRM objects (deals, pipelines, stages, accounts, account contacts, notes, tasks, task types,
     * custom field meta): generic in-memory CRUD. Accounts support `search` (name contains); a
     * second link of the same contact and account answers 422.
     *
     * @param array<mixed> $query
     * @param array<mixed> $body
     */
    private function crmEndpoint(string $method, string $resource, ?int $id, array $query, array $body): MockResponse
    {
        $singular = self::CRM_RESOURCES[$resource];
        $this->crm[$resource] ??= [];
        if ($method === 'GET' && $id === null) {
            $items = [];
            $search = \is_string($query['search'] ?? null) ? mb_strtolower($query['search']) : null;
            $filters = \is_array($query['filters'] ?? null) ? $query['filters'] : [];
            foreach ($this->crm[$resource] as $itemId => $item) {
                if ($search !== null && !str_contains(mb_strtolower(self::text($item['name'] ?? '')), $search)) {
                    continue;
                }
                if (isset($filters['d_groupid']) && self::text($item['group'] ?? '') !== self::text($filters['d_groupid'])) {
                    continue;
                }
                $items[] = ['id' => (string) $itemId] + $item;
            }

            return self::json([$resource => $items, 'meta' => ['total' => (string) \count($items)]]);
        }
        if ($id !== null && !isset($this->crm[$resource][$id])) {
            return self::json(['message' => 'No Result found for ' . $singular . ' with id ' . $id], 404);
        }
        $attributes = \is_array($body[$singular] ?? null) ? $body[$singular] : [];
        if ($method === 'POST' && $id === null) {
            if ($resource === 'accountContacts') {
                foreach ($this->crm[$resource] as $link) {
                    if (self::text($link['contact'] ?? '') === self::text($attributes['contact'] ?? '') && self::text($link['account'] ?? '') === self::text($attributes['account'] ?? '')) {
                        return self::json(['errors' => [['title' => 'The contact is already associated with the account', 'code' => 'duplicate']]], 422);
                    }
                }
            }
            $newId = $this->nextId++;
            $this->crm[$resource][$newId] = $attributes;

            return self::json([$singular => ['id' => (string) $newId] + $attributes], 201);
        }
        if ($method === 'PUT' && $id !== null) {
            $this->crm[$resource][$id] = array_replace($this->crm[$resource][$id], $attributes);

            return self::json([$singular => ['id' => (string) $id] + $this->crm[$resource][$id]]);
        }
        if ($method === 'DELETE' && $id !== null) {
            unset($this->crm[$resource][$id]);

            return self::json([]);
        }

        return self::json([$singular => ['id' => (string) $id] + $this->crm[$resource][(int) $id]]);
    }

    /**
     * Site and event tracking settings: switches, tracking code, whitelist (422 for a listed
     * domain, 403 while site tracking is off) and event names.
     *
     * @param array<mixed> $body
     */
    private function trackingEndpoint(string $method, string $path, array $body): MockResponse
    {
        $name = static fn (string $key, string $inner): string => \is_array($body[$key] ?? null) && \is_string($body[$key][$inner] ?? null) ? $body[$key][$inner] : '';

        return match (true) {
            $method === 'PUT' && $path === 'siteTracking' => (function () use ($body): MockResponse {
                $this->trackingEnabled['site'] = \is_array($body['siteTracking'] ?? null) && ($body['siteTracking']['enabled'] ?? false) === true;

                return self::json(['siteTracking' => ['enabled' => $this->trackingEnabled['site']]]);
            })(),
            $method === 'PUT' && $path === 'eventTracking' => (function () use ($body): MockResponse {
                $this->trackingEnabled['event'] = \is_array($body['eventTracking'] ?? null) && ($body['eventTracking']['enabled'] ?? false) === true;

                return self::json(['eventTracking' => ['enabled' => $this->trackingEnabled['event']]]);
            })(),
            $method === 'GET' && $path === 'siteTracking/code' => self::json(['code' => "<script>pgo('setAccount', '650000123'); pgo('process');</script>"]),
            $method === 'GET' && $path === 'siteTrackingDomains' => self::json(['siteTrackingDomains' => array_map(static fn (string $domain): array => ['name' => $domain], $this->siteTrackingDomains)]),
            $method === 'POST' && $path === 'siteTrackingDomains' => match (true) {
                !($this->trackingEnabled['site'] ?? false) => self::json(['message' => 'Site tracking is disabled'], 403),
                \in_array($name('siteTrackingDomain', 'name'), $this->siteTrackingDomains, true) => self::json(['errors' => [['title' => 'Domain already exists']]], 422),
                default => (function () use ($name): MockResponse {
                    $this->siteTrackingDomains[] = $name('siteTrackingDomain', 'name');

                    return self::json(['siteTrackingDomain' => ['name' => $name('siteTrackingDomain', 'name')]], 201);
                })(),
            },
            $method === 'GET' && $path === 'eventTrackingEvents' => self::json(['eventTrackingEvents' => array_map(static fn (string $event): array => ['name' => $event], $this->eventNames)]),
            $method === 'POST' && $path === 'eventTrackingEvents' => (function () use ($name): MockResponse {
                $this->eventNames[] = $name('eventTrackingEvent', 'name');

                return self::json(['eventTrackingEvent' => ['name' => $name('eventTrackingEvent', 'name')]], 201);
            })(),
            default => self::json(['message' => 'Not found'], 404),
        };
    }

    /**
     * Webhooks: list (one page), create, update (replaces) and delete. The signature secret is
     * blanked in answers like in ActiveCampaign.
     *
     * @param array<mixed> $body
     */
    private function webhookEndpoint(string $method, string $path, array $body): MockResponse
    {
        $id = preg_match('#^webhooks/(\d+)$#', $path, $match) === 1 ? (int) $match[1] : null;
        $data = \is_array($body['webhook'] ?? null) ? $body['webhook'] : [];
        $public = static function (int $id, array $webhook): array {
            unset($webhook['headers']);

            return ['id' => (string) $id] + $webhook;
        };

        return match (true) {
            $method === 'GET' && $id === null => self::json([
                'webhooks' => array_values(array_map($public, array_keys($this->webhooks), $this->webhooks)),
                'meta' => ['total' => (string) \count($this->webhooks)],
            ]),
            $method === 'POST' && $id === null => (function () use ($data, $public): MockResponse {
                $id = $this->nextId++;
                $this->webhooks[$id] = $data;

                return self::json(['webhook' => $public($id, $data)], 201);
            })(),
            $id === null || !isset($this->webhooks[$id]) => self::json(['message' => 'No Result found'], 404),
            $method === 'PUT' => (function () use ($id, $data, $public): MockResponse {
                $this->webhooks[$id] = $data;

                return self::json(['webhook' => $public($id, $data)]);
            })(),
            $method === 'DELETE' => (function () use ($id): MockResponse {
                unset($this->webhooks[$id]);

                return self::json([]);
            })(),
            default => self::json(['webhook' => $public($id, $this->webhooks[$id])]),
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
            $method === 'POST' && $path === 'contact/sync' && $email !== null => $this->syncContact($email, $contact),
            $method === 'GET' && $id !== null => isset($this->contacts[$id]) ? self::json(['contact' => ['id' => (string) $id, 'email' => $this->contacts[$id]]]) : self::json(['message' => 'No Result found'], 404),
            $method === 'PUT' && $id !== null => $this->updateContact($id, $email),
            $method === 'DELETE' && $id !== null => isset($this->contacts[$id]) ? $this->deleteContact($id) : self::json(['message' => 'No Result found'], 404),
            $method === 'GET' && $path === 'contacts' && isset($query['email']) => self::json(['contacts' => $this->findContacts($query['email']), 'meta' => ['total' => '0']]),
            $method === 'GET' && $path === 'contacts' && array_diff(array_keys($query), ['limit', 'offset', 'id_greater', 'listid', 'status', 'orders']) === [] => $this->listContacts($query),
            $method === 'GET' && $path === 'contacts' => self::json(['contacts' => [], 'meta' => ['total' => '0']]),
            $method === 'POST' && $path === 'contactLists' => self::json(['contactList' => ['id' => (string) $this->nextId++] + (\is_array($body['contactList'] ?? null) ? $body['contactList'] : [])]),
            $method === 'POST' && $path === 'notes' => self::json(['note' => ['id' => (string) $this->nextId++]], 201),
            $method === 'POST' && $path === 'contactAutomations' => self::json(['contactAutomation' => ['id' => (string) $this->nextId++] + (\is_array($body['contactAutomation'] ?? null) ? $body['contactAutomation'] : [])], 201),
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
     * contact/sync: upsert by e-mail; field values of the body are stored like POST fieldValues.
     *
     * @param array<mixed> $contact
     */
    private function syncContact(string $email, array $contact): MockResponse
    {
        $id = $this->upsert($email);
        foreach (\is_array($contact['fieldValues'] ?? null) ? $contact['fieldValues'] : [] as $value) {
            if (\is_array($value) && is_numeric($value['field'] ?? null)) {
                $this->fieldValues[$id][(int) $value['field']] = \is_scalar($value['value'] ?? null) ? (string) $value['value'] : '';
            }
        }

        return self::json(['contact' => ['id' => (string) $id, 'email' => $email]]);
    }

    /**
     * DeepData customers and orders: create (customers: one per e-mail and connection, else 422),
     * get, update (merge), delete and lists filtered by attributes.
     *
     * @param array<mixed> $query
     * @param array<mixed> $body
     */
    private function ecomEndpoint(string $method, string $path, array $query, array $body): MockResponse
    {
        $customers = str_starts_with($path, 'ecomCustomers');
        $key = $customers ? 'ecomCustomer' : 'ecomOrder';
        $store = &$this->{$customers ? 'ecomCustomers' : 'ecomOrders'};
        $data = \is_array($body[$key] ?? null) ? $body[$key] : [];
        $id = preg_match('#^ecom(?:Customers|Orders)/(\d+)$#', $path, $match) === 1 ? (int) $match[1] : null;

        if ($method === 'GET' && $id === null) {
            $filters = \is_array($query['filters'] ?? null) ? $query['filters'] : [];
            $found = [];
            foreach ($store as $storedId => $item) {
                foreach ($filters as $field => $value) {
                    if (self::scalar($item[$field] ?? null) !== self::scalar($value)) {
                        continue 2;
                    }
                }
                $found[] = ['id' => (string) $storedId] + $item;
            }

            $limit = is_numeric($query['limit'] ?? null) ? (int) $query['limit'] : 20;
            $offset = is_numeric($query['offset'] ?? null) ? (int) $query['offset'] : 0;

            return self::json([$key . 's' => \array_slice($found, $offset, $limit), 'meta' => ['total' => (string) \count($found)]]);
        }
        if ($method === 'POST' && $id === null) {
            if ($customers) {
                foreach ($store as $item) {
                    if (($item['email'] ?? null) === ($data['email'] ?? null) && self::scalar($item['connectionid'] ?? null) === self::scalar($data['connectionid'] ?? null)) {
                        return self::json(['errors' => [['title' => 'The email address already exists', 'code' => 'duplicate']]], 422);
                    }
                }
            }
            $id = $this->nextId++;
            $store[$id] = $data;

            return self::json([$key => ['id' => (string) $id] + $data], 201);
        }
        if ($id === null || !isset($store[$id])) {
            return self::json(['message' => 'No Result found'], 404);
        }

        return match ($method) {
            'GET' => self::json([$key => ['id' => (string) $id] + $store[$id]]),
            'PUT' => self::json([$key => ['id' => (string) $id] + ($store[$id] = $data + $store[$id])]),
            'DELETE' => (function () use (&$store, $id): MockResponse {
                unset($store[$id]);

                return self::json([]);
            })(),
            default => self::json(['message' => 'No Result found'], 404),
        };
    }

    private static function scalar(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * Tags (search matches substrings, case-insensitively) and tags of contacts.
     *
     * @param array<mixed> $query
     * @param array<mixed> $body
     */
    private function tagEndpoint(string $method, string $path, array $query, array $body): MockResponse
    {
        if ($method === 'GET' && $path === 'tags') {
            $search = \is_string($query['search'] ?? null) ? mb_strtolower($query['search']) : '';
            $tags = [];
            foreach ($this->tags as $id => $name) {
                if ($search === '' || str_contains(mb_strtolower($name), $search)) {
                    $tags[] = ['id' => (string) $id, 'tag' => $name, 'tagType' => 'contact'];
                }
            }

            return self::json(['tags' => $tags, 'meta' => ['total' => (string) \count($tags)]]);
        }
        if ($method === 'GET' && preg_match('#^tags/(\d+)$#', $path, $match) === 1) {
            return isset($this->tags[(int) $match[1]])
                ? self::json(['tag' => ['id' => $match[1], 'tag' => $this->tags[(int) $match[1]], 'tagType' => 'contact']])
                : self::json(['message' => 'No Result found'], 404);
        }
        if ($method === 'POST' && $path === 'tags') {
            $tag = \is_array($body['tag'] ?? null) ? $body['tag'] : [];
            $id = $this->nextId++;
            $this->tags[$id] = \is_string($tag['tag'] ?? null) ? $tag['tag'] : '';

            return self::json(['tag' => ['id' => (string) $id, 'tag' => $this->tags[$id], 'tagType' => 'contact']], 201);
        }
        if ($method === 'GET' && preg_match('#^contacts/(\d+)/contactTags$#', $path, $match) === 1) {
            $list = [];
            foreach ($this->contactTags as $id => $contactTag) {
                if ($contactTag['contact'] === (int) $match[1]) {
                    $list[] = ['id' => (string) $id, 'contact' => (string) $contactTag['contact'], 'tag' => (string) $contactTag['tag']];
                }
            }

            return self::json(['contactTags' => $list]);
        }
        if ($method === 'POST' && $path === 'contactTags') {
            $contactTag = \is_array($body['contactTag'] ?? null) ? $body['contactTag'] : [];
            $contact = \is_int($contactTag['contact'] ?? null) ? $contactTag['contact'] : 0;
            $tag = \is_int($contactTag['tag'] ?? null) ? $contactTag['tag'] : 0;
            if (!isset($this->tags[$tag])) {
                return self::json(['message' => 'No Result found for Tag with id ' . $tag], 404);
            }

            return self::json(['contactTag' => ['id' => (string) $this->tagContact($contact, $tag), 'contact' => (string) $contact, 'tag' => (string) $tag]], 201);
        }
        if ($method === 'DELETE' && preg_match('#^contactTags/(\d+)$#', $path, $match) === 1) {
            if (!isset($this->contactTags[(int) $match[1]])) {
                return self::json(['message' => 'No Result found'], 404);
            }
            unset($this->contactTags[(int) $match[1]]);

            return self::json([]);
        }

        return self::json(['message' => 'No Result found'], 404);
    }

    /**
     * Adds a tag to a contact (as a marketer would by hand); returns the contactTag id.
     */
    public function tagContact(int $contactId, int $tagId): int
    {
        foreach ($this->contactTags as $id => $contactTag) {
            if ($contactTag === ['contact' => $contactId, 'tag' => $tagId]) {
                return $id;
            }
        }
        $id = $this->nextId++;
        $this->contactTags[$id] = ['contact' => $contactId, 'tag' => $tagId];

        return $id;
    }

    /**
     * @return list<string> tag names of a contact, sorted
     */
    public function tagNamesOf(int $contactId): array
    {
        $names = [];
        foreach ($this->contactTags as $contactTag) {
            if ($contactTag['contact'] === $contactId) {
                $names[] = $this->tags[$contactTag['tag']] ?? '?';
            }
        }
        sort($names);

        return $names;
    }

    public function createTag(string $name): int
    {
        $id = $this->nextId++;
        $this->tags[$id] = $name;

        return $id;
    }

    /**
     * Custom fields with sideloaded options and list relations (one page), options and relations.
     *
     * @param array<mixed> $body
     */
    private function fieldEndpoint(string $method, string $path, array $body): MockResponse
    {
        if ($method === 'POST' && $path === 'fieldValues') {
            $value = \is_array($body['fieldValue'] ?? null) ? $body['fieldValue'] : [];
            $contact = is_numeric($value['contact'] ?? null) ? (int) $value['contact'] : 0;
            $field = is_numeric($value['field'] ?? null) ? (int) $value['field'] : 0;
            if (!isset($this->contacts[$contact])) {
                return self::json(['message' => 'No Result found for Subscriber with id ' . $contact], 404);
            }
            $this->fieldValues[$contact][$field] = \is_scalar($value['value'] ?? null) ? (string) $value['value'] : '';

            return self::json(['fieldValue' => ['id' => (string) $this->nextId++, 'contact' => (string) $contact, 'field' => (string) $field, 'value' => $this->fieldValues[$contact][$field]]], 201);
        }
        if ($method === 'GET' && $path === 'fields') {
            $fields = $options = $relations = [];
            foreach ($this->fields as $id => $field) {
                $fields[] = ['id' => (string) $id, 'title' => $field['title'], 'type' => $field['type'], 'perstag' => $field['perstag']];
                foreach ($field['options'] as $value => $label) {
                    $options[] = ['id' => (string) $this->nextId++, 'field' => (string) $id, 'value' => (string) $value, 'label' => $label];
                }
                foreach ($field['lists'] as $list) {
                    $relations[] = ['id' => (string) $this->nextId++, 'field' => (string) $id, 'relid' => (string) $list];
                }
            }

            return self::json(['fields' => $fields, 'fieldOptions' => $options, 'fieldRels' => $relations, 'meta' => ['total' => (string) \count($fields)]]);
        }
        if ($method === 'POST' && $path === 'fields') {
            $field = \is_array($body['field'] ?? null) ? $body['field'] : [];
            $id = $this->nextId++;
            $this->fields[$id] = [
                'title' => \is_string($field['title'] ?? null) ? $field['title'] : '',
                'type' => \is_string($field['type'] ?? null) ? $field['type'] : 'text',
                'perstag' => \is_string($field['perstag'] ?? null) ? $field['perstag'] : '',
                'options' => [],
                'lists' => [],
            ];

            return self::json(['field' => ['id' => (string) $id] + $this->fields[$id]], 201);
        }
        if ($method === 'POST' && $path === 'fieldOption/bulk') {
            foreach (\is_array($body['fieldOptions'] ?? null) ? $body['fieldOptions'] : [] as $option) {
                $id = \is_array($option) && is_numeric($option['field'] ?? null) ? (int) $option['field'] : 0;
                if (isset($this->fields[$id]) && \is_array($option) && \is_scalar($option['value'] ?? null)) {
                    $this->fields[$id]['options'][(string) $option['value']] = \is_scalar($option['label'] ?? null) ? (string) $option['label'] : '';
                }
            }

            return self::json(['meta' => ['success' => true]]);
        }
        if ($method === 'POST' && $path === 'fieldRels') {
            $relation = \is_array($body['fieldRel'] ?? null) ? $body['fieldRel'] : [];
            $id = is_numeric($relation['field'] ?? null) ? (int) $relation['field'] : 0;
            if (isset($this->fields[$id]) && is_numeric($relation['relid'] ?? null)) {
                $this->fields[$id]['lists'][] = (int) $relation['relid'];
            }

            return self::json(['fieldRel' => ['id' => (string) $this->nextId++] + $relation], 201);
        }

        return self::json(['message' => 'No Result found'], 404);
    }

    /**
     * Ecommerce GraphQL: bulkUpsertProducts upserts by (legacyConnectionId, storePrimaryId) with patch
     * semantics and answers with the products' ids.
     *
     * @param array<mixed> $body
     */
    private function graphQl(array $body): MockResponse
    {
        ++$this->graphQlCalls;
        $query = \is_string($body['query'] ?? null) ? $body['query'] : '';
        $variables = \is_array($body['variables'] ?? null) ? $body['variables'] : [];
        /** @var list<array<string, mixed>> $products */
        $products = \is_array($variables['products'] ?? null) ? array_values(array_filter($variables['products'], 'is_array')) : [];

        $fault = $this->graphQlFault === null ? null : ($this->graphQlFault)($this->graphQlCalls, $products);
        if ($fault !== null) {
            return $fault;
        }
        if (!str_contains($query, 'bulkUpsertProducts(products: $products)')) {
            return self::json(['errors' => [['message' => 'Unknown operation', 'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED']]]]);
        }

        $answer = [];
        foreach ($products as $product) {
            $key = self::scalar($product['legacyConnectionId'] ?? '') . ':' . self::scalar($product['storePrimaryId'] ?? '');
            $this->products[$key] = array_replace($this->products[$key] ?? ['id' => (string) $this->nextId++], $product);
            $answer[] = ['id' => $this->products[$key]['id'], 'storePrimaryId' => $product['storePrimaryId'] ?? null];
        }

        return self::json(['data' => ['bulkUpsertProducts' => $answer]]);
    }

    /**
     * ActiveCampaign allows 5 requests per second and account: a sixth request within one second
     * is a violation.
     */
    private function withinRateLimit(string $host, string $path): bool
    {
        $now = microtime(true);
        $recent = array_values(array_filter($this->recentRequests[$host] ?? [], static fn (float $time): bool => $time > $now - 1.0));
        $recent[] = $now;
        $this->recentRequests[$host] = $recent;
        if (\count($recent) <= 5) {
            return true;
        }
        $this->rateLimitViolations[] = \sprintf('%.3F %s %s', $now, $host, $path);

        return false;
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

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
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
                $contactId = $this->upsert($email);
                // @todo sandbox: bulk_import assumed to create unknown tags by name
                foreach (\is_array($contact) && \is_array($contact['tags'] ?? null) ? $contact['tags'] : [] as $name) {
                    $tagId = \is_string($name) ? array_search($name, $this->tags, true) : false;
                    if (\is_string($name)) {
                        $this->tagContact($contactId, \is_int($tagId) ? $tagId : $this->createTag($name));
                    }
                }
            }
        }
        $batchId = 'batch-' . $this->nextId++;
        $this->batches[$batchId] = $failed;

        return self::json(['success' => 1, 'queued_contacts' => \count($contacts), 'batchId' => $batchId, 'message' => 'Contact import queued']);
    }

    /**
     * A DeepData connection of another integration (e.g. service "mothership").
     */
    public function addEcomConnection(string $service, string $externalId, string $name): int
    {
        $id = $this->nextId++;
        $this->ecomConnections[$id] = ['service' => $service, 'externalid' => $externalId, 'name' => $name, 'status' => '1', 'syncStatus' => '0', 'linkUrl' => 'https://shop.example.com'];

        return $id;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function addEcomRecord(bool $customer, array $attributes): int
    {
        $id = $this->nextId++;
        if ($customer) {
            $this->ecomCustomers[$id] = $attributes;
        } else {
            $this->ecomOrders[$id] = $attributes;
        }

        return $id;
    }

    /**
     * @param list<int> $unsubscribedLists lists the contact unsubscribed from
     */
    public function addContact(string $email, array $unsubscribedLists = []): int
    {
        $id = $this->upsert($email);
        foreach ($unsubscribedLists as $list) {
            $this->contactListStatus[$id][$list] = 2;
        }

        return $id;
    }

    public function addField(string $title, string $perstag, string $type = 'text'): int
    {
        $id = $this->nextId++;
        $this->fields[$id] = ['title' => $title, 'type' => $type, 'perstag' => $perstag, 'options' => [], 'lists' => []];

        return $id;
    }

    /**
     * An account in which another shop integration (Mothership) was used: its DeepData connection
     * with customers and orders keyed by order number, contacts (one unsubscribed from $listId, one
     * only in ActiveCampaign) and three of its contact fields. Orders: order number => e-mail.
     *
     * @param array<string, string> $orders
     * @param list<string>          $contacts
     *
     * @return array{connection: int, customers: array<string, int>, orders: array<string, int>, contacts: array<string, int>, fields: array<string, int>}
     */
    public function seedOtherIntegration(array $orders, array $contacts, ?string $unsubscribed = null, int $listId = 1, string $updatedAt = '2026-01-10T10:00:00+00:00'): array
    {
        $connection = $this->addEcomConnection('mothership', 'shop-1', 'Mothership – My shop');
        $seed = ['connection' => $connection, 'customers' => [], 'orders' => [], 'contacts' => [], 'fields' => []];
        foreach ($orders as $number => $email) {
            $seed['customers'][$email] ??= $this->addEcomRecord(true, ['connectionid' => (string) $connection, 'externalid' => 'ms-' . md5($email), 'email' => $email, 'acceptsMarketing' => '1']);
            $seed['orders'][(string) $number] = $this->addEcomRecord(false, [
                'connectionid' => (string) $connection, 'customerid' => (string) $seed['customers'][$email], 'externalid' => (string) $number,
                'orderNumber' => (string) $number, 'email' => $email, 'totalPrice' => '10000', 'currency' => 'EUR', 'updated_date' => $updatedAt,
            ]);
        }
        foreach ([...$contacts, ...array_values($orders)] as $email) {
            $seed['contacts'][$email] = $this->addContact($email, $email === $unsubscribed ? [$listId] : []);
        }
        $seed['fields'] = [
            'MS_LAST_ORDER_DATE' => $this->addField('Last order date', 'MS_LAST_ORDER_DATE', 'date'),
            'MS_TOTAL_SPENT' => $this->addField('Total spent', 'MS_TOTAL_SPENT'),
            'MS_ABANDONED_CART_PRODUCT' => $this->addField('Abandoned cart product', 'MS_ABANDONED_CART_PRODUCT'),
        ];

        return $seed;
    }

    /**
     * @param array<mixed> $query
     */
    private function listConnections(array $query): MockResponse
    {
        $filters = \is_array($query['filters'] ?? null) ? $query['filters'] : [];
        $found = [];
        foreach ($this->ecomConnections as $id => $connection) {
            foreach ($filters as $field => $value) {
                if (self::scalar($connection[$field] ?? null) !== self::scalar($value)) {
                    continue 2;
                }
            }
            $found[] = ['id' => (string) $id] + $connection;
        }

        return self::json(['connections' => $found, 'meta' => ['total' => (string) \count($found)]]);
    }

    /**
     * Contacts in id order: `id_greater`, `listid` with `status`, `limit` and `offset`.
     *
     * @param array<mixed> $query
     */
    private function listContacts(array $query): MockResponse
    {
        $after = is_numeric($query['id_greater'] ?? null) ? (int) $query['id_greater'] : 0;
        $list = is_numeric($query['listid'] ?? null) ? (int) $query['listid'] : null;
        $status = is_numeric($query['status'] ?? null) ? (int) $query['status'] : null;
        $found = [];
        if ($status !== null && $list === null) {
            return self::json(['contacts' => [], 'meta' => ['total' => '0']]);
        }
        $ids = array_keys($this->contacts);
        sort($ids);
        foreach ($ids as $id) {
            if ($id <= $after || ($list !== null && ($this->contactListStatus[$id][$list] ?? null) !== ($status ?? 1))) {
                continue;
            }
            $found[] = ['id' => (string) $id, 'email' => $this->contacts[$id]];
        }
        $limit = is_numeric($query['limit'] ?? null) ? (int) $query['limit'] : 20;
        $offset = is_numeric($query['offset'] ?? null) ? (int) $query['offset'] : 0;

        return self::json(['contacts' => \array_slice($found, $offset, $limit), 'meta' => ['total' => (string) \count($found)]]);
    }

    private function createdConnection(?string $body): MockResponse
    {
        $data = json_decode((string) $body, true);
        $connection = \is_array($data) && \is_array($data['connection'] ?? null) ? $data['connection'] : [];

        return self::json(['connection' => $connection + ['id' => (string) $this->nextConnectionId++, 'status' => 1, 'syncStatus' => 0]], 201);
    }
}
