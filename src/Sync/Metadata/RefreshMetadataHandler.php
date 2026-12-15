<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Metadata;

use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RefreshMetadataHandler
{
    /**
     * @param iterable<MetadataRefresherInterface> $refreshers
     */
    public function __construct(
        #[AutowireIterator(MetadataRefresherInterface::TAG)]
        private iterable $refreshers,
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clientProvider,
        private OperationRetrier $retrier,
    ) {
    }

    public function __invoke(RefreshMetadataMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            return;
        }

        $this->retrier->run($message, fn () => $this->refresh($connection));
    }

    /**
     * Refreshes the metadata of the connection now (command line); errors are thrown.
     *
     * @throws \Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException
     * @throws \Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException
     */
    public function refresh(ConnectionEntity $connection): void
    {
        $client = $this->clientProvider->forConnection($connection->getId());
        foreach ($this->refreshers as $refresher) {
            $refresher->refresh($client, $connection);
        }
    }

    public function hasRefreshers(): bool
    {
        foreach ($this->refreshers as $refresher) {
            return true;
        }

        return false;
    }
}
