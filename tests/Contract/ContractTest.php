<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Contract;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * Contract test against a real ActiveCampaign sandbox account (nightly workflow). Skipped unless
 * AC_SANDBOX_URL and AC_SANDBOX_KEY are set. Every object it creates is named mvx-contract-<run>
 * and deleted again; about 20 requests per run, spaced by the plugin's own rate limiter.
 * With AC_CONTRACT_RECORD=1 the responses are written to build/contract/ for comparison.
 */
#[CoversNothing]
final class ContractTest extends TestCase
{
    private ActiveCampaignClient $client;

    private string $run;

    /** @var list<string> paths to DELETE in tearDown */
    private array $cleanup = [];

    protected function setUp(): void
    {
        $url = (string) getenv('AC_SANDBOX_URL');
        $key = (string) getenv('AC_SANDBOX_KEY');
        if ($url === '' || $key === '') {
            static::markTestSkipped('AC_SANDBOX_URL and AC_SANDBOX_KEY are not set.');
        }

        $clock = new NativeClock();
        $pool = new ArrayAdapter();
        $cooldowns = new CooldownRegistry($pool, $clock);
        $limiter = new AccountRateLimiter($pool, new LockFactory(new InMemoryStore()), $clock, $cooldowns, maxWaitSeconds: 30.0);
        $logger = new ApiLogger(new NullLogger(), new Redactor(), new ModuleConfig(new StaticSystemConfigService()));
        $this->client = (new ActiveCampaignClientFactory(HttpClient::create(), $limiter, $cooldowns, $logger, $clock))
            ->create(ConnectionCredentials::fromStrings($url, $key));
        $this->run = 'mvx-contract-' . (getenv('GITHUB_RUN_ID') ?: bin2hex(random_bytes(4)));
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as $path) {
            try {
                $this->client->rest()->delete($path);
            } catch (\Throwable) {
                // best effort: the sweeper of the next run removes leftovers
            }
        }
    }

    public function testAccountEndpoints(): void
    {
        $this->assertShape('users/me', $this->get('users/me'));
        $this->assertShape('settings/account', $this->get('settings/account'));
        $this->assertShape('lists', $this->get('lists', ['limit' => 5]));
        $this->assertShape('fields', $this->get('fields', ['limit' => 5]));
        $this->assertShape('connections', $this->get('connections', ['limit' => 5]));
        $this->assertShape('webhooks', $this->get('webhooks', ['limit' => 5]));
    }

    public function testContactAndTagLifecycle(): void
    {
        $this->sweepLeftovers();
        $email = $this->run . '@example.com';

        $contact = $this->record('contact', $this->client->rest()->post('contact/sync', ['contact' => ['email' => $email, 'firstName' => 'Contract']], true)->json()->raw());
        $this->assertShape('contact', $contact);
        $contactId = self::id($contact, 'contact');
        $this->cleanup[] = 'contacts/' . $contactId;

        $this->assertShape('contact', $this->get('contacts/' . $contactId));
        $this->assertShape('contacts', $this->get('contacts', ['email' => $email]));

        $tag = $this->record('tag', $this->client->rest()->post('tags', ['tag' => ['tag' => $this->run, 'tagType' => 'contact', 'description' => 'contract test']])->json()->raw());
        $this->assertShape('tag', $tag);
        $tagId = self::id($tag, 'tag');
        $this->cleanup[] = 'tags/' . $tagId;
        $this->assertShape('tags', $this->get('tags', ['search' => $this->run]));

        $contactTag = $this->record('contactTag', $this->client->rest()->post('contactTags', ['contactTag' => ['contact' => $contactId, 'tag' => $tagId]])->json()->raw());
        $this->assertShape('contactTag', $contactTag);
    }

    /**
     * Removes contacts and tags of earlier runs that could not clean up (older than a day).
     */
    private function sweepLeftovers(): void
    {
        $dayAgo = time() - 86400;
        $tags = $this->get('tags', ['search' => 'mvx-contract-', 'limit' => 50])['tags'] ?? [];
        foreach (\is_array($tags) ? $tags : [] as $tag) {
            if (\is_array($tag) && self::olderThan($tag, $dayAgo)) {
                $this->client->rest()->delete('tags/' . self::id(['tag' => $tag], 'tag'));
            }
        }
        $contacts = $this->get('contacts', ['search' => 'mvx-contract-', 'limit' => 50])['contacts'] ?? [];
        foreach (\is_array($contacts) ? $contacts : [] as $contact) {
            if (\is_array($contact) && self::olderThan($contact, $dayAgo)) {
                $this->client->rest()->delete('contacts/' . self::id(['contact' => $contact], 'contact'));
            }
        }
    }

    /**
     * @param array<string, scalar> $query
     *
     * @return array<mixed>
     */
    private function get(string $path, array $query = []): array
    {
        return $this->record(str_replace('/', '_', $path), $this->client->rest()->get($path, $query)->json()->raw());
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function record(string $name, array $data): array
    {
        if (getenv('AC_CONTRACT_RECORD') === '1') {
            $dir = \dirname(__DIR__, 2) . '/build/contract';
            is_dir($dir) || mkdir($dir, 0o777, true);
            file_put_contents($dir . '/' . $name . '.json', json_encode($data, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR));
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     */
    private static function id(array $data, string $object): string
    {
        $id = \is_array($data[$object] ?? null) ? ($data[$object]['id'] ?? null) : null;
        static::assertTrue(\is_string($id) || \is_int($id), $object . ' without id');

        return (string) $id;
    }

    /**
     * @param array<mixed> $object
     */
    private static function olderThan(array $object, int $timestamp): bool
    {
        $created = \is_string($object['cdate'] ?? null) ? strtotime($object['cdate']) : false;

        return $created !== false && $created < $timestamp;
    }

    /**
     * @param array<mixed> $data
     */
    private function assertShape(string $shape, array $data): void
    {
        static::assertSame([], Shapes::violations($shape, $data), 'ActiveCampaign changed the response of ' . $shape);
    }
}
