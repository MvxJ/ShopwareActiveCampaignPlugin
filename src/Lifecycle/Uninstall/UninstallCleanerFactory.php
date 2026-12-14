<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\Connection;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Logger;
use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionCredentialsProvider;
use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretCipher;
use Mvx\ActiveCampaign\Connection\Secret\SecretKey;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Single registration point for uninstall cleaners.
 *
 * During uninstall the plugin is already deactivated, so none of its own services exist in the
 * container and a tagged iterator cannot be used. The cleaners are therefore built by hand from
 * public core services. Add new cleaners here. Remote cleaners (priority >=
 * UninstallCleanerInterface::REMOTE_PRIORITY) also run with "keep user data" (remote()).
 */
final class UninstallCleanerFactory
{
    /**
     * @param list<string> $tables
     */
    public static function create(ContainerInterface $container, array $tables = PluginTables::ALL, ?HttpClientInterface $httpClient = null): UninstallCleanerChain
    {
        $connection = self::connection($container);

        return new UninstallCleanerChain(
            [
                ...self::remoteCleaners($container, $connection, $httpClient),
                new ScheduledTaskCleaner($connection),
                new SystemConfigCleaner($connection),
                new MessengerQueueCleaner($connection),
                new FormMailCleaner($connection),
                new FlowCleaner($connection),
                new DropTablesCleaner($connection, $tables),
            ],
            self::logger($container),
        );
    }

    /**
     * Only the remote cleaners (uninstall with "keep user data").
     */
    public static function remote(ContainerInterface $container, ?HttpClientInterface $httpClient = null): UninstallCleanerChain
    {
        return new UninstallCleanerChain(self::remoteCleaners($container, self::connection($container), $httpClient), self::logger($container));
    }

    /**
     * The webhook cleaner with an API client built by hand: secret key from the environment or
     * APP_SECRET, an in-memory rate limiter and no API logging.
     *
     * @return list<UninstallCleanerInterface>
     */
    private static function remoteCleaners(ContainerInterface $container, Connection $connection, ?HttpClientInterface $httpClient): array
    {
        $appSecret = $container->hasParameter('kernel.secret') ? $container->getParameter('kernel.secret') : '';
        $environmentKey = $_SERVER['MVX_ACTIVE_CAMPAIGN_SECRET_KEY'] ?? $_ENV['MVX_ACTIVE_CAMPAIGN_SECRET_KEY'] ?? getenv('MVX_ACTIVE_CAMPAIGN_SECRET_KEY');
        $systemConfig = $container->get(SystemConfigService::class);
        if (!\is_string($appSecret) || !$systemConfig instanceof SystemConfigService) {
            return [];
        }
        try {
            $key = SecretKey::fromConfiguration(\is_string($environmentKey) ? $environmentKey : null, $appSecret);
        } catch (\InvalidArgumentException) {
            return [];
        }

        $clock = new NativeClock();
        $pool = new ArrayAdapter();
        $cooldowns = new CooldownRegistry($pool, $clock);
        // the plugin's HTTP client while its services still exist (test environment: the mock)
        $httpClient ??= $container->has('mvx_active_campaign.http_client') ? $container->get('mvx_active_campaign.http_client') : null;
        $clients = new ActiveCampaignClientFactory(
            $httpClient instanceof HttpClientInterface ? $httpClient : HttpClient::create(),
            new AccountRateLimiter($pool, new LockFactory(new InMemoryStore()), $clock, $cooldowns),
            $cooldowns,
            new ApiLogger(new NullLogger(), new Redactor(), new ModuleConfig($systemConfig)),
            $clock,
            timeoutSeconds: 10.0,
        );

        return [new WebhookUninstallCleaner(
            $connection,
            new ConnectionCredentialsProvider($connection, new ConnectionSecretStore($connection, new SecretCipher($key))),
            $clients,
            self::logger($container),
        )];
    }

    private static function connection(ContainerInterface $container): Connection
    {
        $connection = $container->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new \LogicException('The database connection is not available.');
        }

        return $connection;
    }

    /**
     * The application logger is a private service, so it is used only when a project exposes it;
     * otherwise warnings go to the PHP error log (stderr on the command line).
     */
    private static function logger(ContainerInterface $container): LoggerInterface
    {
        $logger = $container->has('logger') ? $container->get('logger') : null;

        return $logger instanceof LoggerInterface
            ? $logger
            : new Logger('mvx_active_campaign', [new ErrorLogHandler()]);
    }
}
