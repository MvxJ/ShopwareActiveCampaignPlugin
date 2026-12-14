<?php

declare(strict_types=1);

/*
 * Worker process of TagResolverConcurrencyTest: resolves one tag name through the real resolver,
 * lock and API client against a fake ActiveCampaign that keeps its tags in a shared file and
 * answers searches slowly. Prints the resolved tag id.
 *
 * Usage: php tag-worker.php <lock-dir> <tags-file> <name>
 */

use Composer\Autoload\ClassLoader;
use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagResolver;
use Mvx\ActiveCampaign\Tests\Unit\Contact\Tag\InMemoryTagIdStore;
use Psr\Log\NullLogger;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\Lock\Store\InMemoryStore;

$pluginRoot = dirname(__DIR__, 4);
$autoload = array_values(array_filter(
    [$pluginRoot . '/vendor/autoload.php', dirname($pluginRoot, 3) . '/vendor/autoload.php'],
    'is_file',
))[0] ?? throw new RuntimeException('No vendor/autoload.php found');
$loader = require $autoload;
if (!$loader instanceof ClassLoader) {
    throw new RuntimeException('Unexpected autoloader');
}
$loader->addPsr4('Mvx\\ActiveCampaign\\', $pluginRoot . '/src/');
$loader->addPsr4('Mvx\\ActiveCampaign\\Tests\\', $pluginRoot . '/tests/');

[, $lockDir, $tagsFile, $name] = $argv;

/** @return array<int, string> */
$readTags = static function () use ($tagsFile): array {
    $data = json_decode((string) @file_get_contents($tagsFile), true);

    return is_array($data) ? $data : [];
};

$http = new MockHttpClient(static function (string $method, string $url, array $options) use ($tagsFile, $readTags): MockResponse {
    if ($method === 'GET') {
        usleep(150_000);
        $tags = [];
        foreach ($readTags() as $id => $tag) {
            $tags[] = ['id' => (string) $id, 'tag' => $tag, 'tagType' => 'contact'];
        }

        return new MockResponse((string) json_encode(['tags' => $tags, 'meta' => ['total' => (string) count($tags)]]), ['http_code' => 200]);
    }

    $body = json_decode(is_string($options['body'] ?? null) ? $options['body'] : '', true);
    $tag = is_array($body) && is_array($body['tag'] ?? null) && is_string($body['tag']['tag'] ?? null) ? $body['tag']['tag'] : '';
    $handle = fopen($tagsFile, 'c+');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        throw new RuntimeException('Cannot lock the tags file');
    }
    $tags = json_decode((string) stream_get_contents($handle), true);
    $tags = is_array($tags) ? $tags : [];
    $id = count($tags) + 1;
    $tags[$id] = $tag;
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, (string) json_encode($tags));
    flock($handle, LOCK_UN);
    fclose($handle);

    return new MockResponse((string) json_encode(['tag' => ['id' => (string) $id, 'tag' => $tag, 'tagType' => 'contact']]), ['http_code' => 201]);
});

$clock = new NativeClock();
$pool = new ArrayAdapter();
$cooldowns = new CooldownRegistry($pool, $clock);
$limiter = new AccountRateLimiter($pool, new LockFactory(new InMemoryStore()), $clock, $cooldowns);
$logger = new ApiLogger(new NullLogger(), new Redactor(), new ModuleConfig(new StaticSystemConfigService()));
$client = (new ActiveCampaignClientFactory($http, $limiter, $cooldowns, $logger, $clock))
    ->create(ConnectionCredentials::fromStrings('https://example.api-us1.com', 'token'));

$resolver = new TagResolver(new InMemoryTagIdStore(), new LockFactory(new FlockStore($lockDir)));
echo $resolver->idFor($client->tags(), '0190a1b2c3d4e5f60718293a4b5c6d7f', $name);
