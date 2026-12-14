<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Action;

use Mvx\ActiveCampaign\Flow\Aware\ActiveCampaignContactAware;
use Mvx\ActiveCampaign\Flow\Dispatch\FlowActionDispatcher;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Flow\Dispatching\Action\FlowAction;
use Shopware\Core\Content\Flow\Dispatching\StorableFlow;
use Shopware\Core\Framework\Event\CustomerAware;
use Shopware\Core\Framework\Event\OrderAware;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Base of the plugin's flow actions: only queues a message (no transaction, no API call) and never
 * throws, so an ActiveCampaign problem never stops the other actions of the flow. Tagged flow.action
 * with its name as key in services.php.
 */
abstract class AbstractActiveCampaignFlowAction extends FlowAction
{
    public function __construct(
        private readonly FlowActionDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private readonly LoggerInterface $logger,
    ) {
    }

    abstract public static function type(): FlowActionType;

    final public static function getName(): string
    {
        return static::type()->actionName();
    }

    /**
     * @return array<int, string>
     */
    public function requirements(): array
    {
        return [CustomerAware::class, OrderAware::class, ActiveCampaignContactAware::class];
    }

    final public function handleFlow(StorableFlow $flow): void
    {
        try {
            $this->dispatcher->dispatch(static::type(), $flow);
        } catch (\Throwable $error) {
            $this->logger->error('ActiveCampaign flow action failed', ['action' => static::type()->value, 'flow' => $flow->getName(), 'exception' => $error]);
        }
    }
}
