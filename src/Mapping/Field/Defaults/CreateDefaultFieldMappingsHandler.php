<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Defaults;

use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Creates the default field mappings of a connection in the queue. A connection deleted before or
 * while the message runs ends the message without a retry (its mappings would fail on the foreign
 * key, its API calls on the missing credentials).
 */
#[AsMessageHandler]
final readonly class CreateDefaultFieldMappingsHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private DefaultFieldMappingCreator $creator,
        private OperationRetrier $retrier,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(CreateDefaultFieldMappingsMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            return;
        }

        $this->retrier->run($message, function () use ($message): void {
            try {
                $this->creator->create($message->connectionId);
            } catch (\Throwable $error) {
                if ($this->resolver->get($message->connectionId, Context::createCLIContext()) !== null) {
                    throw $error;
                }
                $this->logger->info('Default field mappings skipped: the connection was deleted', ['connectionId' => $message->connectionId]);
            }
        });
    }
}
