<?php

declare(strict_types=1);

/*
 * Worker process of RateLimitConcurrencyTest: sends $count requests through the real transport and
 * rate limiter to a mock HTTP client that appends the send time to a shared file.
 *
 * Usage: php worker.php <cache-dir> <lock-dir> <times-file> <count>
 */

use Composer\Autoload\ClassLoader;
use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Psr\Log\NullLogger;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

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

[, $cacheDir, $lockDir, $timesFile, $count] = $argv;

$clock = new NativeClock();
$pool = new FilesystemAdapter('mvx_rate_limit_test', 0, $cacheDir);
$cooldowns = new CooldownRegistry($pool, $clock);
$limiter = new AccountRateLimiter($pool, new LockFactory(new FlockStore($lockDir)), $clock, $cooldowns);

$http = new MockHttpClient(static function () use ($timesFile): MockResponse {
    file_put_contents($timesFile, sprintf("%.6F\n", microtime(true)), FILE_APPEND | LOCK_EX);

    return new MockResponse('{"contacts":[]}', ['http_code' => 200]);
});

$logger = new ApiLogger(new NullLogger(), new Redactor(), new ModuleConfig(new StaticSystemConfigService()));
$client = (new ActiveCampaignClientFactory($http, $limiter, $cooldowns, $logger, $clock))
    ->create(ConnectionCredentials::fromStrings('https://example.api-us1.com', 'token'));

for ($i = 0; $i < (int) $count; ++$i) {
    $client->rest()->get('contacts', ['limit' => 1]);
}
