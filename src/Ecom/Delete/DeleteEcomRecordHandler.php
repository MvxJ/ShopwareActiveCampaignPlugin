<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Delete;

use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * DELETE ecomOrders/{id} or ecomCustomers/{id}; an object that is already gone (404) counts as
 * deleted.
 */
#[AsMessageHandler]
final readonly class DeleteEcomRecordHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clientProvider,
        private OperationRetrier $retrier,
    ) {
    }

    public function __invoke(DeleteEcomRecordMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection) || !is_numeric($message->remoteId)) {
            return;
        }

        $this->retrier->run($message, function () use ($message): void {
            $client = $this->clientProvider->forConnection($message->connectionId);
            try {
                if ($message->type === DeleteEcomRecordMessage::CUSTOMER) {
                    $client->ecomCustomers()->delete((int) $message->remoteId);
                } else {
                    $client->ecomOrders()->delete((int) $message->remoteId);
                }
            } catch (NotFoundException) {
                // already deleted in ActiveCampaign
            }
        });
    }
}
