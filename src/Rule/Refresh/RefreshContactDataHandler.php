<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Refresh;

use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RefreshContactDataHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private ModuleConfig $moduleConfig,
        private ContactDataRefresher $refresher,
        private OperationRetrier $retrier,
    ) {
    }

    public function __invoke(RefreshContactDataMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !RuleDataPullHandler::isEnabled($connection, $this->moduleConfig)) {
            return;
        }
        if ($message->attempt === 0 && $this->refresher->isFresh($connection->getId(), $message->customerId)) {
            return;
        }

        $this->retrier->run($message, function () use ($connection, $message): void {
            $this->refresher->refresh($this->clients->forConnection($connection->getId()), $connection->getId(), $message->customerId);
        });
    }
}
