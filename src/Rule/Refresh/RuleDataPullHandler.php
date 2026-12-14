<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Refresh;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RuleDataPullHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private ModuleConfig $moduleConfig,
        private RuleDataPuller $puller,
        private OperationRetrier $retrier,
    ) {
    }

    public function __invoke(RuleDataPullMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !self::isEnabled($connection, $this->moduleConfig)) {
            return;
        }

        $this->retrier->run($message, function () use ($connection): void {
            $this->puller->pull($this->clients->forConnection($connection->getId()), $connection->getId());
        });
    }

    /**
     * Usable connection with the module switch on and the module enabled for one of its channels.
     */
    public static function isEnabled(ConnectionEntity $connection, ModuleConfig $moduleConfig): bool
    {
        if (!ConnectionResolver::isUsable($connection) || !ConnectionModuleGate::allows($connection, Module::RuleBuilder)) {
            return false;
        }
        foreach ($connection->getSalesChannels()?->getIds() ?? [] as $salesChannelId) {
            if (\is_string($salesChannelId) && $moduleConfig->isEnabled(Module::RuleBuilder, $salesChannelId)) {
                return true;
            }
        }

        return false;
    }
}
