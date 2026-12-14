<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Single registration point for uninstall cleaners.
 *
 * During uninstall the plugin is already deactivated, so none of its own services exist in the
 * container and a tagged iterator cannot be used. The cleaners are therefore built by hand from
 * public core services. Add new cleaners here, for example a cleaner for the message queue or
 * a best-effort cleaner that removes the webhooks registered in ActiveCampaign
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
                new DropTablesCleaner($connection, $tables),
            ],
            self::logger($container),
        );
    }

    private static function logger(ContainerInterface $container): LoggerInterface
    {
        $logger = $container->has('logger') ? $container->get('logger') : null;

        return $logger instanceof LoggerInterface ? $logger : new NullLogger();
    }
}
