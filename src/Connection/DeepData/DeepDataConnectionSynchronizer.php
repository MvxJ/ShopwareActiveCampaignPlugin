<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\DeepData;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomConnectionPayload;

/**
 * Creates the DeepData (e-commerce) connection of a plugin connection in ActiveCampaign. The
 * external id is the id of the plugin connection, which never changes; when ActiveCampaign already
 * has a connection with that id (HTTP 422, e.g. after a reinstall), it is adopted.
 *
 * @todo sandbox: shape of the "already exists" error
 */
final readonly class DeepDataConnectionSynchronizer
{
    public const SERVICE = 'shopware';

    /**
     * @throws ActiveCampaignApiException
     *
     * @return string id of the DeepData connection in ActiveCampaign
     */
    public function ensure(ActiveCampaignClient $client, string $connectionId, string $name, string $linkUrl, string $logoUrl = ''): string
    {
        $payload = new EcomConnectionPayload(self::SERVICE, strtolower($connectionId), $name, $logoUrl, $linkUrl);

        try {
            return (string) $client->ecomConnections()->create($payload)->id;
        } catch (ValidationException $e) {
            $existing = $client->ecomConnections()->findByExternalId(self::SERVICE, strtolower($connectionId));
            if ($existing === null) {
                throw $e;
            }

            return (string) $existing->id;
        }
    }
}
