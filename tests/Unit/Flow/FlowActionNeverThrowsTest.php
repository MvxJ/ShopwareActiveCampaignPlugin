<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Flow;

use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Flow\Action\AbstractActiveCampaignFlowAction;
use Mvx\ActiveCampaign\Flow\Action\AddAutomationAction;
use Mvx\ActiveCampaign\Flow\Action\AddTagAction;
use Mvx\ActiveCampaign\Flow\Aware\ActiveCampaignContactAware;
use Mvx\ActiveCampaign\Flow\Dispatch\FlowActionDispatcher;
use Mvx\ActiveCampaign\Flow\Dispatch\FlowConsentChecker;
use Mvx\ActiveCampaign\Flow\Dispatch\FlowTargetResolver;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Flow\Dispatching\StorableFlow;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\CustomerAware;
use Shopware\Core\Framework\Event\OrderAware;
use Symfony\Component\Clock\MockClock;

#[CoversClass(AbstractActiveCampaignFlowAction::class)]
final class FlowActionNeverThrowsTest extends TestCase
{
    public function testNamesAndRequirements(): void
    {
        static::assertSame('action.mvx_active_campaign.add_automation', AddAutomationAction::getName());
        $action = new AddTagAction($this->dispatcher(new \RuntimeException('unused')), new Logger('test'));
        static::assertSame([CustomerAware::class, OrderAware::class, ActiveCampaignContactAware::class], $action->requirements());
    }

    public function testAnErrorIsLoggedAndNeverThrown(): void
    {
        $logs = new TestHandler();
        $action = new AddTagAction($this->dispatcher(new \RuntimeException('database gone')), new Logger('test', [$logs]));

        $action->handleFlow(new StorableFlow('checkout.order.placed', Context::createDefaultContext(), [OrderAware::ORDER_ID => str_repeat('a', 32)]));

        static::assertTrue($logs->hasErrorThatContains('ActiveCampaign flow action failed'));
    }

    private function dispatcher(\Throwable $error): FlowActionDispatcher
    {
        $db = $this->createMock(Connection::class);
        $db->method('fetchAssociative')->willThrowException($error);
        return new FlowActionDispatcher(
            new FlowTargetResolver($db),
            self::unused(ConnectionModuleGate::class),
            self::unused(ConnectionResolver::class),
            self::unused(ModuleConfig::class),
            new FlowConsentChecker($db),
            self::unused(SyncDispatcher::class),
            new MockClock(),
            new Logger('test'),
        );
    }

    /**
     * A collaborator the test never reaches.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function unused(string $class): object
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }
}
