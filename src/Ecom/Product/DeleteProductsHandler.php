<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * One bulkUpsertProducts with the hidden payloads of the deleted products. deleteProduct is not
 * used: it needs the ActiveCampaign id and takes one call per product.
 */
#[AsMessageHandler]
final readonly class DeleteProductsHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clientProvider,
        private OperationRetrier $retrier,
    ) {
    }

    public function __invoke(DeleteProductsMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection) || $message->productIds === []) {
            return;
        }

        $this->retrier->run($message, function () use ($message): void {
            ProductMutation::send(
                $this->clientProvider->forConnection($message->connectionId),
                array_map(static fn (string $id): array => ProductMutation::hidden($id, $message->legacyConnectionId), $message->productIds),
            );
        });
    }
}
