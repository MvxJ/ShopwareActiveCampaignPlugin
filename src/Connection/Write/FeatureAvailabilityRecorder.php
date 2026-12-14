<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Write;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ConnectionTest\AccountFeature;
use Mvx\ActiveCampaign\Api\ConnectionTest\FeatureAvailability;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Indexer\ChannelConnectionMap;
use Mvx\ActiveCampaign\Log\LogCategory;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Records at runtime that the account plan lacks a feature (the connection test probe may pass on
 * plans that cannot write, e.g. custom object records need the Enterprise plan). The module gate then
 * stops the feature's records: no state rows, no messages. Records of the feature that were never
 * sent lose their state rows, so the sync grid shows no failures. The connection status stays as it
 * is; the next successful connection test probes the feature again.
 */
final readonly class FeatureAvailabilityRecorder
{
    /** @var array<string, RemoteType> */
    private const REMOTE_TYPES = [
        AccountFeature::CustomObjects->value => RemoteType::CustomObjectRecord,
    ];

    public function __construct(
        private Connection $connection,
        private ConnectionResolver $resolver,
        private ChannelConnectionMap $channels,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return bool whether the availability changed
     */
    public function markUnavailable(string $connectionId, AccountFeature $feature, string $reason): bool
    {
        if (!Uuid::isValid($connectionId)) {
            return false;
        }
        $id = Uuid::fromHexToBytes($connectionId);
        $path = '$.' . $feature->value;
        $changed = (int) $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `features` = JSON_SET(COALESCE(`features`, JSON_OBJECT()), :path, :value)
             WHERE `id` = :id AND (`features` IS NULL OR JSON_UNQUOTE(JSON_EXTRACT(`features`, :path)) IS NULL OR JSON_UNQUOTE(JSON_EXTRACT(`features`, :path)) <> :value)',
            ['path' => $path, 'value' => FeatureAvailability::Unavailable->value, 'id' => $id],
        ) > 0;

        $remoteType = self::REMOTE_TYPES[$feature->value] ?? null;
        if ($remoteType !== null) {
            $this->connection->executeStatement(
                'DELETE FROM `activecampaign_sync_state` WHERE `connection_id` = ? AND `remote_type` = ? AND `remote_id` IS NULL',
                [$id, $remoteType->value],
            );
        }
        if ($changed) {
            $this->resolver->reset();
            $this->channels->reset();
            $this->logger->warning('The ActiveCampaign plan does not include {feature}; the module is paused until the next connection test', [
                'feature' => $feature->value,
                'category' => LogCategory::Sync->value,
                'code' => 'feature_unavailable',
                'connectionId' => strtolower($connectionId),
                'reason' => mb_substr($reason, 0, 512),
            ]);
        }

        return $changed;
    }
}
