<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Delete;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * DELETE customObjects/records/{schemaId}/external/{externalId} for every id; a record that is
 * already gone (404) counts as deleted. Afterwards the sync state rows that outlived the delete are
 * removed (a review stays in Shopware when its customer is deleted).
 */
#[AsMessageHandler]
final readonly class DeleteCustomObjectRecordsHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clientProvider,
        private OperationRetrier $retrier,
        private Connection $connection,
    ) {
    }

    public function __invoke(DeleteCustomObjectRecordsMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            return;
        }
        $done = $this->retrier->run($message, function () use ($message): void {
            $client = $this->clientProvider->forConnection($message->connectionId)->customObjects();
            foreach ($message->externalIds as $externalId) {
                try {
                    $client->deleteRecordByExternalId($message->schemaId, $externalId);
                } catch (NotFoundException) {
                    // already deleted in ActiveCampaign
                }
            }
        });
        if (!$done) {
            return;
        }
        $ids = array_values(array_filter($message->externalIds, Uuid::isValid(...)));
        if ($ids !== []) {
            $this->connection->executeStatement(
                'DELETE FROM `activecampaign_sync_state` WHERE `connection_id` = :connection AND `remote_type` = :type AND `entity_id` IN (:ids)',
                ['connection' => Uuid::fromHexToBytes($message->connectionId), 'type' => RemoteType::CustomObjectRecord->value, 'ids' => Uuid::fromHexToBytesList($ids)],
                ['ids' => ArrayParameterType::BINARY],
            );
        }
    }
}
