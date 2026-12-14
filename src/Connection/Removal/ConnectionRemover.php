<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Removal;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionCollection;
use Mvx\ActiveCampaign\Connection\Exception\ConnectionException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Deletes a connection. With $removeRemoteData the data it created in ActiveCampaign is removed
 * first; if that fails, nothing is deleted unless $force is set. A plain DAL delete (Admin API)
 * removes the connection locally only.
 */
final readonly class ConnectionRemover
{
    /**
     * @param iterable<ConnectionRemoteCleanupInterface> $cleanups
     * @param EntityRepository<ConnectionCollection> $activecampaignConnectionRepository
     */
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clientProvider,
        private EntityRepository $activecampaignConnectionRepository,
        #[AutowireIterator(ConnectionRemoteCleanupInterface::TAG)]
        private iterable $cleanups,
    ) {
    }

    public function remove(string $connectionId, bool $removeRemoteData, bool $force, Context $context): RemovalReport
    {
        $connection = $this->resolver->get($connectionId, $context) ?? throw ConnectionException::notFound($connectionId);

        $steps = [];
        if ($removeRemoteData) {
            try {
                $client = $this->clientProvider->forConnection($connectionId);
            } catch (ConnectionUnavailableException $e) {
                $client = null;
                $steps[] = ['step' => 'credentials', 'status' => RemovalReport::FAILED, 'message' => $e->getMessage()];
            }

            if ($client !== null) {
                foreach ($this->cleanups as $cleanup) {
                    try {
                        $removed = $cleanup->cleanUp($connection, $client);
                        $steps[] = ['step' => $cleanup->name(), 'status' => $removed ? RemovalReport::REMOVED : RemovalReport::SKIPPED, 'message' => null];
                    } catch (ActiveCampaignApiException $e) {
                        $steps[] = ['step' => $cleanup->name(), 'status' => RemovalReport::FAILED, 'message' => $e->getMessage()];
                    }
                }
            }
        }

        $report = new RemovalReport($steps);
        if ($report->hasFailures() && !$force) {
            throw ConnectionException::remoteCleanupFailed($steps);
        }

        $context->scope(Context::SYSTEM_SCOPE, fn (Context $systemContext) => $this->activecampaignConnectionRepository->delete([['id' => $connectionId]], $systemContext));

        return $report->withDeleted();
    }
}
