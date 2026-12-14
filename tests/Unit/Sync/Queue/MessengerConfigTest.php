<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Sync\Queue;

use Mvx\ActiveCampaign\Sync\Queue\ActiveCampaignMessageInterface;
use Mvx\ActiveCampaign\Sync\Queue\BulkImportStatusMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkLaneMessageInterface;
use Mvx\ActiveCampaign\Sync\Queue\BulkSyncMessage;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/**
 * The production defaults of the plugin transports are persistent (doctrine) and the routing sends
 * every plugin message to the activecampaign transport.
 */
#[CoversNothing]
final class MessengerConfigTest extends TestCase
{
    public function testTransportsRoutingAndAdminWorker(): void
    {
        $container = new ContainerBuilder();
        foreach (['framework', 'shopware'] as $alias) {
            $container->registerExtension(new class($alias) extends Extension {
                public function __construct(private readonly string $alias)
                {
                }

                public function load(array $configs, ContainerBuilder $container): void
                {
                }

                public function getAlias(): string
                {
                    return $this->alias;
                }
            });
        }

        (new PhpFileLoader($container, new FileLocator(\dirname(__DIR__, 4) . '/src/Resources/config/packages')))
            ->load('mvx_active_campaign_messenger.php');

        $parameters = $container->getParameterBag()->all();
        static::assertSame('doctrine://default?queue_name=activecampaign&auto_setup=false', $parameters['env(MVX_ACTIVE_CAMPAIGN_MESSENGER_DSN)'] ?? null);
        static::assertSame('doctrine://default?queue_name=activecampaign_bulk&auto_setup=false', $parameters['env(MVX_ACTIVE_CAMPAIGN_MESSENGER_BULK_DSN)'] ?? null);

        $framework = $container->getExtensionConfig('framework')[0] ?? [];
        $transports = self::at($framework, 'messenger', 'transports');
        static::assertIsArray($transports);
        static::assertSame(['activecampaign', 'activecampaign_bulk'], array_keys($transports));
        static::assertSame(3, self::at($transports, 'activecampaign', 'retry_strategy', 'max_retries'));

        $shopware = $container->getExtensionConfig('shopware')[0] ?? [];
        static::assertSame([
            BulkSyncMessage::class => 'activecampaign_bulk',
            BulkImportStatusMessage::class => 'activecampaign_bulk',
            BulkLaneMessageInterface::class => 'activecampaign_bulk',
            ActiveCampaignMessageInterface::class => 'activecampaign',
        ], self::at($shopware, 'messenger', 'routing_overwrite'));
        static::assertSame(['activecampaign', 'activecampaign_bulk'], self::at($shopware, 'admin_worker', 'transports'));
    }

    private static function at(mixed $config, string ...$path): mixed
    {
        foreach ($path as $key) {
            $config = \is_array($config) ? ($config[$key] ?? null) : null;
        }

        return $config;
    }
}
