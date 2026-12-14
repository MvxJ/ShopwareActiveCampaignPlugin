<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionCollection;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionSalesChannelDefinition;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Finds the ActiveCampaign connection of a sales channel. A sales channel has at most one
 * connection; when it is inactive, has no API key or unusable credentials, the channel has no
 * connection at all. There is deliberately no default or fallback connection.
 *
 * Results are memoized per request and cleared when a connection or an assignment is written.
 */
final class ConnectionResolver implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, ConnectionEntity|null> */
    private array $bySalesChannel = [];

    /**
     * @param EntityRepository<ConnectionCollection> $activecampaignConnectionRepository
     */
    public function __construct(
        private readonly EntityRepository $activecampaignConnectionRepository,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ConnectionDefinition::ENTITY_NAME . '.written' => 'reset',
            ConnectionDefinition::ENTITY_NAME . '.deleted' => 'reset',
            ConnectionSalesChannelDefinition::ENTITY_NAME . '.written' => 'reset',
            ConnectionSalesChannelDefinition::ENTITY_NAME . '.deleted' => 'reset',
        ];
    }

    public function forSalesChannel(string $salesChannelId, Context $context): ?ConnectionEntity
    {
        if (\array_key_exists($salesChannelId, $this->bySalesChannel)) {
            return $this->bySalesChannel[$salesChannelId];
        }

        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('salesChannels.id', $salesChannelId))
            ->setLimit(1);

        $connection = $this->activecampaignConnectionRepository->search($criteria, $context)->getEntities()->first();
        if ($connection !== null && !self::isUsable($connection)) {
            $connection = null;
        }

        return $this->bySalesChannel[$salesChannelId] = $connection;
    }

    public function get(string $connectionId, Context $context): ?ConnectionEntity
    {
        $criteria = (new Criteria([$connectionId]))->addAssociation('salesChannels.domains');

        return $this->activecampaignConnectionRepository->search($criteria, $context)->getEntities()->first();
    }

    public function reset(): void
    {
        $this->bySalesChannel = [];
    }

    /**
     * Active, with an API key and credentials that can be used.
     */
    public static function isUsable(ConnectionEntity $connection): bool
    {
        return $connection->isActive() && $connection->hasApiKey() && $connection->getStatus()->isUsable();
    }
}
