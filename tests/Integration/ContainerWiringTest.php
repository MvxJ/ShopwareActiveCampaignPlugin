<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration;

use Monolog\Logger;
use Mvx\ActiveCampaign\Admin\Controller\StatusController;
use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTester;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Command\ApiTestCommand;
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

    public function testApiServicesArePublicForTheConnectionLayer(): void
    {
        $container = static::getKernel()->getContainer();

        $factory = $container->get(ActiveCampaignClientFactory::class);
        static::assertInstanceOf(ActiveCampaignClientFactory::class, $factory);
        static::assertInstanceOf(ConnectionTester::class, $container->get(ConnectionTester::class));
        static::assertSame(
            'example.api-us1.com',
            $factory->transport(ConnectionCredentials::fromStrings('https://example.api-us1.com', 'token'))->accountKey(),
        );
    }

    public function testApiLoggerUsesTheActiveCampaignChannel(): void
    {
        $apiLogger = static::getContainer()->get(ApiLogger::class);
        static::assertInstanceOf(ApiLogger::class, $apiLogger);

        $logger = (new \ReflectionProperty(ApiLogger::class, 'logger'))->getValue($apiLogger);
        static::assertInstanceOf(Logger::class, $logger);
        static::assertSame('activecampaign', $logger->getName());
    }

    public function testRateLimiterUsesTheSharedPoolAndParameters(): void
    {
        $container = static::getContainer();

        static::assertInstanceOf(AccountRateLimiter::class, $container->get(AccountRateLimiter::class));
        static::assertTrue($container->has('cache.mvx_active_campaign.rate_limiter'));
        static::assertSame(250, $container->getParameter('mvx_active_campaign.rate_limit.intervals_ms')['default'] ?? null);
        static::assertSame(5.0, $container->getParameter('mvx_active_campaign.rate_limit.max_wait_seconds'));
    }

    public function testApiTestCommandIsRegistered(): void
    {
        $command = (new Application(static::getKernel()))->find('mvx-active-campaign:api:test');
        if ($command instanceof LazyCommand) {
            $command = $command->getCommand();
        }

        static::assertInstanceOf(ApiTestCommand::class, $command);
    }

    public function testLifecycleClassesAreNotServices(): void
    {
        $container = static::getContainer();

        static::assertFalse($container->has(UninstallCleanerFactory::class));
        static::assertFalse($container->has(DropTablesCleaner::class));
    }
}
