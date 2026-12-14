<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration;

use Mvx\ActiveCampaign\Admin\Controller\StatusController;
use Mvx\ActiveCampaign\Command\StatusCommand;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\DropTablesCleaner;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\UninstallCleanerFactory;
use Mvx\ActiveCampaign\MvxActiveCampaign;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Plugin\KernelPluginCollection;
use Shopware\Core\Framework\Test\TestCaseBase\KernelTestBehaviour;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Routing\RouterInterface;

#[CoversNothing]
final class ContainerWiringTest extends TestCase
{
    use KernelTestBehaviour;

    public function testPluginIsLoadedAndActive(): void
    {
        $plugins = static::getContainer()->get(KernelPluginCollection::class);
        static::assertInstanceOf(KernelPluginCollection::class, $plugins);
        $plugin = $plugins->get(MvxActiveCampaign::class);

        static::assertInstanceOf(MvxActiveCampaign::class, $plugin);
        static::assertTrue($plugin->isActive());
    }

    public function testServicesAreAutowired(): void
    {
        $container = static::getContainer();

        static::assertInstanceOf(ModuleConfig::class, $container->get(ModuleConfig::class));
        static::assertInstanceOf(StatusCommand::class, $container->get(StatusCommand::class));
    }

    public function testControllerIsPublicAndRouted(): void
    {
        static::assertInstanceOf(StatusController::class, static::getKernel()->getContainer()->get(StatusController::class));

        $router = static::getContainer()->get('router');
        static::assertInstanceOf(RouterInterface::class, $router);

        $route = $router->getRouteCollection()->get('api.action.mvx-active-campaign.status');
        static::assertNotNull($route);
        static::assertSame('/api/_action/mvx-active-campaign/status', $route->getPath());
        static::assertSame(['api'], $route->getDefault('_routeScope'));
        static::assertSame(['system_config:read'], $route->getDefault('_acl'));
    }

    public function testCommandIsRegistered(): void
    {
        $application = new Application(static::getKernel());

        $command = $application->find('mvx-active-campaign:status');
        if ($command instanceof LazyCommand) {
            $command = $command->getCommand();
        }

        static::assertInstanceOf(StatusCommand::class, $command);
    }

    public function testLifecycleClassesAreNotServices(): void
    {
        $container = static::getContainer();

        static::assertFalse($container->has(UninstallCleanerFactory::class));
        static::assertFalse($container->has(DropTablesCleaner::class));
    }
}
