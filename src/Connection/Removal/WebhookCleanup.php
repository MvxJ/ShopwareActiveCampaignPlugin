<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Removal;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Webhook\Setup\WebhookUrlBuilder;

/**
 * Deletes the webhooks registered for a connection: exactly those whose URL contains
 * /mvx-active-campaign/webhook/<connection id>. Other webhooks of the account are not touched.
 */
final readonly class WebhookCleanup implements ConnectionRemoteCleanupInterface
{
    public function name(): string
    {
        return 'webhooks';
    }

    public function cleanUp(ConnectionEntity $connection, ActiveCampaignClient $client): bool
    {
        return self::deleteFor($client, $connection->getId()) > 0;
    }

    /**
     * @return int number of webhooks deleted
     */
    public static function deleteFor(ActiveCampaignClient $client, string $connectionId): int
    {
        $deleted = 0;
        foreach ($client->webhooks()->all() as $webhook) {
            if (WebhookUrlBuilder::isOfConnection($webhook->url, $connectionId)) {
                try {
                    $client->webhooks()->delete($webhook->id);
                    ++$deleted;
                } catch (NotFoundException) {
                    // already gone
                }
            }
        }

        return $deleted;
    }
}
