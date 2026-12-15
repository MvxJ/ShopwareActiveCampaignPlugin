<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Tracking;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Cache\StorefrontCacheInvalidator;
use Mvx\ActiveCampaign\Storefront\Tracking\TrackingPageSubscriber;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\Framework\Adapter\Cache\Event\AddCacheTagEvent;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SystemConfig\Event\SystemConfigChangedEvent;
use Shopware\Core\Test\TestDefaults;
use Shopware\Storefront\Page\GenericPageLoadedEvent;
use Shopware\Storefront\Page\Page;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Storefront pages carry a cache tag of the plugin, and changes of the connections or the plugin
 * configuration invalidate it, so tracking and form settings reach cached pages at once.
 */
#[CoversClass(StorefrontCacheInvalidator::class)]
#[CoversClass(TrackingPageSubscriber::class)]
final class StorefrontCacheInvalidationTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IntegrationTestBehaviour;

    public function testEveryStorefrontPageIsTagged(): void
    {
        $tags = [];
        $listener = static function (AddCacheTagEvent $event) use (&$tags): void {
            $tags = [...$tags, ...$event->tags];
        };
        $dispatcher = $this->dispatcher();
        $dispatcher->addListener(AddCacheTagEvent::class, $listener);
        try {
            $factory = static::getContainer()->get(SalesChannelContextFactory::class);
            static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);
            $context = $factory->create(Uuid::randomHex(), TestDefaults::SALES_CHANNEL);
            $subscriber = static::getContainer()->get(TrackingPageSubscriber::class);
            static::assertInstanceOf(TrackingPageSubscriber::class, $subscriber);
            $subscriber->onPage(new GenericPageLoadedEvent(new Page(), $context, new Request()));
        } finally {
            $dispatcher->removeListener(AddCacheTagEvent::class, $listener);
        }

        static::assertContains(StorefrontCacheInvalidator::TAG, $tags, 'also when tracking is off');
    }

    public function testConnectionAndPluginConfigurationChangesInvalidateTheTag(): void
    {
        $listeners = array_map(
            static fn (mixed $listener): string => \is_array($listener) && \is_object($listener[0]) ? $listener[0]::class : '',
            $this->dispatcher()->getListeners('activecampaign_connection.written'),
        );
        static::assertContains(StorefrontCacheInvalidator::class, $listeners);

        $invalidated = 0;
        $cache = $this->createMock(CacheInvalidator::class);
        $cache->method('invalidate')->willReturnCallback(static function (array $tags) use (&$invalidated): void {
            static::assertSame([StorefrontCacheInvalidator::TAG], $tags);
            ++$invalidated;
        });
        $invalidator = new StorefrontCacheInvalidator($cache);

        $invalidator->onConfigChanged(new SystemConfigChangedEvent(Module::SiteTracking->configKey(), true, null));
        $invalidator->onConfigChanged(new SystemConfigChangedEvent(ConfigKey::FORM_CONFIRM_URL, 'https://pwa.example', TestDefaults::SALES_CHANNEL));
        $invalidator->onConfigChanged(new SystemConfigChangedEvent('core.basicInformation.shopName', 'Shop', null));
        static::assertSame(2, $invalidated, 'only keys of the plugin');

        // a real connection write reaches the subscriber of the container
        $real = 0;
        $spy = $this->createMock(CacheInvalidator::class);
        $spy->method('invalidate')->willReturnCallback(static function (array $tags) use (&$real): void {
            if ($tags === [StorefrontCacheInvalidator::TAG]) {
                ++$real;
            }
        });
        $listener = [new StorefrontCacheInvalidator($spy), 'invalidate'];
        $this->dispatcher()->addListener('activecampaign_connection.written', $listener);
        try {
            $host = 'cache-' . substr(Uuid::randomHex(), 0, 8) . '.api-us1.com';
            FakeActiveCampaign::install(static::getContainer())->account($host, 'token-of-the-cache-test-000000000');
            $id = $this->saveConnection(['apiUrl' => 'https://' . $host, 'apiKey' => 'token-of-the-cache-test-000000000', 'salesChannelIds' => []]);
            $repository = static::getContainer()->get('activecampaign_connection.repository');
            static::assertInstanceOf(EntityRepository::class, $repository);
            $repository->update([['id' => $id, 'name' => 'Renamed']], Context::createDefaultContext());
        } finally {
            $this->dispatcher()->removeListener('activecampaign_connection.written', $listener);
        }
        static::assertGreaterThanOrEqual(2, $real);
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = static::getContainer()->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }
}
