<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Queue;

use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Flow\Execution\FlowActionExecutorInterface;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Performs a queued flow action. The contact is the trigger's contact id, else contact/sync with
 * the e-mail only (finds or creates the contact without changing its fields). Errors go through the
 * OperationRetrier: temporary ones are retried with backoff, permanent ones (unknown list or
 * automation) are logged once and dropped.
 */
#[AsMessageHandler]
final readonly class FlowActionHandler
{
    /**
     * @param iterable<FlowActionExecutorInterface> $executors
     */
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private OperationRetrier $retrier,
        #[AutowireIterator(FlowActionExecutorInterface::TAG)]
        private iterable $executors,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(FlowActionMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            $this->logger->info('Flow action dropped: the connection is not usable', ['connectionId' => $message->connectionId, 'action' => $message->action]);

            return;
        }
        $executor = $this->executorFor($message->action);
        if ($executor === null) {
            $this->logger->warning('Flow action dropped: unknown action', ['connectionId' => $message->connectionId, 'action' => $message->action]);

            return;
        }

        $client = $this->clients->forConnection($message->connectionId);
        $known = $message->contactId;
        $contactId = static function () use ($client, $message, &$known): int {
            return $known ??= $client->contacts()->sync(new ContactPayload($message->email))->id;
        };

        $this->retrier->run($message, static fn () => $executor->execute($client, $message, $contactId));
    }

    private function executorFor(string $action): ?FlowActionExecutorInterface
    {
        foreach ($this->executors as $executor) {
            foreach ($executor->types() as $type) {
                if ($type->value === $action) {
                    return $executor;
                }
            }
        }

        return null;
    }
}
