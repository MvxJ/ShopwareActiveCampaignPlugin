<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\Connection;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Logger;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Single registration point for uninstall cleaners.
 *
 * During uninstall the plugin is already deactivated, so none of its own services exist in the
 * container and a tagged iterator cannot be used. The cleaners are therefore built by hand from
 * public core services. Add new cleaners here, for example a best-effort cleaner that removes the webhooks registered in ActiveCampaign
 * (remote, priority >= UninstallCleanerInterface::REMOTE_PRIORITY).
 */
final class UninstallCleanerFactory
{
    /**
     * @param list<string> $tables
     */
    public static function create(ContainerInterface $container, array $tables = PluginTables::ALL): UninstallCleanerChain
    {
        $connection = $container->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new \LogicException('The database connection is not available.');
        }

        return new UninstallCleanerChain(
            [
                new ScheduledTaskCleaner($connection),
                new SystemConfigCleaner($connection),
                new MessengerQueueCleaner($connection),
                new DropTablesCleaner($connection, $tables),
            ],
            self::logger($container),
        );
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
