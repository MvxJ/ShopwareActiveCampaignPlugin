<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Defaults;

use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Creates the default field mappings of a connection in the queue.
 */
#[AsMessageHandler]
final readonly class CreateDefaultFieldMappingsHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private DefaultFieldMappingCreator $creator,
        private OperationRetrier $retrier,
    ) {
    }

    public function __invoke(CreateDefaultFieldMappingsMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            return;
        }

        $this->retrier->run($message, function () use ($message): void {
            $this->creator->create($message->connectionId);
        });
    }
}
