<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Payload;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;

/**
 * Dispatched for every record after its payload was built and before it is hashed and sent. Other
 * plugins may change the payload or skip the record; the change becomes part of the payload hash, so
 * it is also detected by the indexers.
 */
final class ActiveCampaignPayloadBuiltEvent implements ShopwareEvent
{
    private ?SkipReason $skipReason = null;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public readonly SyncEntity $entity,
        public readonly RemoteType $remoteType,
        public readonly string $entityId,
        public readonly ConnectionEntity $connection,
        public readonly ?string $salesChannelId,
        private array $payload,
        private readonly Context $context,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function setPayload(array $payload): void
    {
        $this->payload = $payload;
    }

    public function skip(string $reasonCode): void
    {
        $this->skipReason = new SkipReason($reasonCode);
    }

    public function getSkipReason(): ?SkipReason
    {
        return $this->skipReason;
    }

    public function getContext(): Context
    {
        return $this->context;
    }
}
