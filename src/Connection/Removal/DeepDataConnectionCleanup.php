<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Removal;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;

/**
 * Deletes the DeepData connection; ActiveCampaign deletes its e-commerce customers and orders
 * with it. A connection adopted from another integration (migration) is never deleted: its history
 * was not created by the plugin.
 */
final readonly class DeepDataConnectionCleanup implements ConnectionRemoteCleanupInterface
{
    public function name(): string
    {
        return 'deepDataConnection';
    }

    public function cleanUp(ConnectionEntity $connection, ActiveCampaignClient $client): bool
    {
        $id = $connection->getDeepDataConnectionId();
        if ($id === null || !ctype_digit($id) || $connection->isDeepDataAdopted()) {
            return false;
        }

        try {
            $client->ecomConnections()->delete((int) $id);
        } catch (NotFoundException) {
            return false;
        }

        return true;
    }
}
