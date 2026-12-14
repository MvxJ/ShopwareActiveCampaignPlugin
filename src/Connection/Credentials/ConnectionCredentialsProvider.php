<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Credentials;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\Exception\InvalidCredentialsConfigurationException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionStatus;
use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretField;
use Mvx\ActiveCampaign\Connection\Secret\SecretUnreadableException;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Builds the API credentials of one connection from its stored, encrypted key.
 */
final readonly class ConnectionCredentialsProvider
{
    public function __construct(
        private Connection $connection,
        private ConnectionSecretStore $secrets,
    ) {
    }

    /**
     * @throws ConnectionUnavailableException
     */
    public function forConnection(string $connectionId): ConnectionCredentials
    {
        if (!Uuid::isValid($connectionId)) {
            throw new ConnectionUnavailableException(\sprintf('Invalid connection id "%s".', $connectionId));
        }

        $row = $this->connection->fetchAssociative(
            'SELECT `api_url`, `deep_data_connection_id` FROM `activecampaign_connection` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($connectionId)],
        );

        if ($row === false || !\is_string($row['api_url'])) {
            throw new ConnectionUnavailableException(\sprintf('ActiveCampaign connection %s does not exist.', $connectionId));
        }

        try {
            $token = $this->secrets->read($connectionId, SecretField::ApiKey);
        } catch (SecretUnreadableException $e) {
            $this->markUnreadable($connectionId, $e);

            throw new ConnectionUnavailableException($e->getMessage(), 0, $e);
        }

        if ($token === null) {
            throw new ConnectionUnavailableException(\sprintf('ActiveCampaign connection %s has no API key.', $connectionId));
        }

        try {
            return ConnectionCredentials::fromStrings(
                $row['api_url'],
                $token,
                \is_string($row['deep_data_connection_id']) ? $row['deep_data_connection_id'] : null,
            );
        } catch (InvalidCredentialsConfigurationException $e) {
            throw new ConnectionUnavailableException($e->getMessage(), 0, $e);
        }
    }

    private function markUnreadable(string $connectionId, SecretUnreadableException $e): void
    {
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `status` = :status, `last_test_error` = :error WHERE `id` = :id',
            [
                'status' => ConnectionStatus::CredentialsUnreadable->value,
                'error' => mb_substr($e->getMessage(), 0, 1024),
                'id' => Uuid::fromHexToBytes($connectionId),
            ],
        );
    }
}
