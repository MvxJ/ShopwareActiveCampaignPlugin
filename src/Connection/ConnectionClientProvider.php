<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionCredentialsProvider;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Shopware\Core\Framework\Context;

/**
 * Bridge between stored connections and the API layer. Queue messages carry the connection id and
 * use forConnection(); request code that only knows the sales channel uses forSalesChannel().
 */
final readonly class ConnectionClientProvider
{
    public function __construct(
        private ConnectionCredentialsProvider $credentials,
        private ActiveCampaignClientFactory $clientFactory,
        private ConnectionResolver $resolver,
    ) {
    }

    /**
     * @throws ConnectionUnavailableException
     */
    public function forConnection(string $connectionId): ActiveCampaignClient
    {
        return $this->clientFactory->create($this->credentials->forConnection($connectionId));
    }

    /**
     * Client of the account assigned to the sales channel, or null when the channel has no usable
     * connection.
     */
    public function forSalesChannel(string $salesChannelId, Context $context): ?ActiveCampaignClient
    {
        $connection = $this->resolver->forSalesChannel($salesChannelId, $context);
        if ($connection === null) {
            return null;
        }

        try {
            return $this->forConnection($connection->getId());
        } catch (ConnectionUnavailableException) {
            $this->resolver->reset();

            return null;
        }
    }
}
