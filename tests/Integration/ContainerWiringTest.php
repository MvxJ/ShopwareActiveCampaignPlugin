<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration;

use Monolog\Logger;
use Mvx\ActiveCampaign\Admin\Controller\ConnectionController;
use Mvx\ActiveCampaign\Admin\Controller\StatusController;
use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTester;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Command\ApiTestCommand;
use Mvx\ActiveCampaign\Command\StatusCommand;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Extension\SalesChannelConnectionExtension;
use Mvx\ActiveCampaign\Connection\Removal\ConnectionRemover;
use Mvx\ActiveCampaign\Connection\Removal\DeepDataConnectionCleanup;
use Mvx\ActiveCampaign\Connection\Write\ConnectionWriter;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\DropTablesCleaner;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\UninstallCleanerFactory;
use Mvx\ActiveCampaign\MvxActiveCampaign;
use Mvx\ActiveCampaign\Sync\State\Extension\SyncStateExtension;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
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
        // services_test.php disables the spacing in the test environment (250 ms in production)
        static::assertSame(0, $container->getParameter('mvx_active_campaign.rate_limit.intervals_ms')['default'] ?? null);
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

    public function testConnectionServicesAndRoutesAreWired(): void
    {
        $container = static::getContainer();

        foreach ([ConnectionResolver::class, ConnectionModuleGate::class, ConnectionClientProvider::class, ConnectionWriter::class, ConnectionRemover::class] as $id) {
            static::assertInstanceOf($id, $container->get($id));
        }

        static::assertInstanceOf(ConnectionController::class, static::getKernel()->getContainer()->get(ConnectionController::class));
        static::assertTrue($container->has('activecampaign_connection.repository'));
        static::assertTrue($container->has('activecampaign_connection_sales_channel.repository'));

        $remover = $container->get(ConnectionRemover::class);
        $iterable = (new \ReflectionProperty(ConnectionRemover::class, 'cleanups'))->getValue($remover);
        static::assertIsIterable($iterable);
        $cleanups = [];
        foreach ($iterable as $cleanup) {
            static::assertIsObject($cleanup);
            $cleanups[] = $cleanup;
        }
        static::assertContainsOnlyInstancesOf(\Mvx\ActiveCampaign\Connection\Removal\ConnectionRemoteCleanupInterface::class, $cleanups);
        static::assertCount(1, array_filter($cleanups, static fn (object $cleanup): bool => $cleanup instanceof DeepDataConnectionCleanup));

        $router = $container->get('router');
        static::assertInstanceOf(RouterInterface::class, $router);
        foreach (['save' => 'activecampaign_connection:update', 'test' => 'activecampaign_connection:update', 'delete' => 'activecampaign_connection:delete'] as $name => $privilege) {
            $route = $router->getRouteCollection()->get('api.action.mvx-active-campaign.connection.' . $name);
            static::assertNotNull($route);
            static::assertSame([$privilege], $route->getDefault('_acl'));
        }
    }

    public function testSyncDefinitionsAndExtensionsAreRegistered(): void
    {
        $registry = static::getContainer()->get(DefinitionInstanceRegistry::class);
        static::assertInstanceOf(DefinitionInstanceRegistry::class, $registry);

        foreach (['activecampaign_sync_state', 'activecampaign_field_mapping', 'activecampaign_list_mapping', 'activecampaign_tag_rule'] as $entity) {
            static::assertTrue(static::getContainer()->has($entity . '.repository'), $entity);
        }

        foreach (['customer', 'newsletter_recipient', 'order', 'product'] as $entity) {
            $field = $registry->getByEntityName($entity)->getField(SyncStateExtension::PROPERTY_NAME);
            static::assertInstanceOf(OneToManyAssociationField::class, $field, $entity);
            static::assertSame(\in_array($entity, ['customer', 'newsletter_recipient'], true), $field->is(CascadeDelete::class), $entity);
        }

        static::assertNotNull($registry->getByEntityName('sales_channel')->getField(SalesChannelConnectionExtension::PROPERTY_NAME));
    }

    public function testLifecycleClassesAreNotServices(): void
    {
        $container = static::getContainer();

        static::assertFalse($container->has(UninstallCleanerFactory::class));
        static::assertFalse($container->has(DropTablesCleaner::class));
    }
}
