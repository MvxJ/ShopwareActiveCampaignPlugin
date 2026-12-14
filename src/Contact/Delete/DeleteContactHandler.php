<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Delete;

use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * DELETE contacts/{id}; a contact that is already gone (404) counts as deleted.
 */
#[AsMessageHandler]
final readonly class DeleteContactHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clientProvider,
        private OperationRetrier $retrier,
    ) {
    }

    public function __invoke(DeleteContactMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection) || !is_numeric($message->contactId)) {
            return;
        }

        $this->retrier->run($message, function () use ($message): void {
            try {
                $this->clientProvider->forConnection($message->connectionId)->contacts()->delete((int) $message->contactId);
            } catch (NotFoundException) {
                // already deleted in ActiveCampaign
            }
        });
    }
}
