<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Setup;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\PermanentApiException;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Metadata\MetadataRefresherInterface;
use Mvx\ActiveCampaign\Webhook\Security\WebhookTokenStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps the webhook of a connection registered in ActiveCampaign. Runs with the metadata refresh
 * (hourly, after connection writes, from the administration and the command line):
 *
 *  - webhooks on (plugin setting for one of the connection's channels and the connection's
 *    module switch): one webhook "Shopware: <name>" with the URL of the connection (token), the
 *    events of the switched-on modules, sources public/admin/system (never api), all lists and the
 *    signature header. Missing: created; different URL, events or sources: updated (base URL moves,
 *    token rotation); duplicates deleted.
 *  - webhooks off: the connection's webhooks are deleted.
 *
 * A webhook that ActiveCampaign deactivated (after a 410) is no longer listed and is created again.
 * The result is stored in activecampaign_connection.webhook_setup for the administration.
 */
final readonly class WebhookRegistrar implements MetadataRefresherInterface
{
    public function __construct(
        private Connection $connection,
        private ModuleConfig $moduleConfig,
        private WebhookTokenStore $tokens,
        private WebhookUrlBuilder $urls,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function refresh(ActiveCampaignClient $client, ConnectionEntity $connection): void
    {
        $setup = ['checkedAt' => $this->clock->now()->format(\DATE_ATOM), 'enabled' => $this->isEnabled($connection)];
        $baseUrl = $this->urls->baseUrl();
        $setup['baseUrlWarning'] = WebhookUrlBuilder::warning($baseUrl);

        try {
            $ours = array_values(array_filter(
                $client->webhooks()->all(),
                static fn ($webhook): bool => WebhookUrlBuilder::isOfConnection($webhook->url, $connection->getId()),
            ));

            if (!$setup['enabled'] || $baseUrl === null) {
                foreach ($ours as $webhook) {
                    $this->delete($client, $webhook->id);
                }
                $this->store($connection->getId(), $setup + ['webhookId' => null, 'error' => $baseUrl === null && $setup['enabled'] ? 'no_base_url' : null]);

                return;
            }

            $token = $this->tokens->ensure($connection->getId());
            $desired = new WebhookDefinition(
                mb_substr('Shopware: ' . $connection->getName(), 0, 255),
                $this->urls->url($baseUrl, $connection->getId(), $token),
                $this->events($connection),
                $token,
            );

            $keep = array_shift($ours);
            foreach ($ours as $duplicate) {
                $this->delete($client, $duplicate->id);
            }
            if ($keep === null) {
                $keep = $client->webhooks()->create($desired->payload());
            } elseif (!$desired->matches($keep)) {
                $keep = $client->webhooks()->update($keep->id, $desired->payload());
            }

            $this->store($connection->getId(), $setup + [
                'webhookId' => $keep->id,
                'url' => WebhookUrlBuilder::masked($desired->url),
                'events' => $desired->events,
                'sources' => WebhookDefinition::SOURCES,
                'error' => null,
            ]);
        } catch (PermanentApiException $e) {
            $this->logger->warning('ActiveCampaign webhook registration failed', ['connectionId' => $connection->getId(), 'status' => $e->getStatusCode(), 'message' => $e->getMessage()]);
            $this->store($connection->getId(), $setup + ['webhookId' => null, 'error' => mb_substr($e->getMessage(), 0, 255)]);
        }
    }

    /**
     * Module setting on for at least one assigned sales channel and the connection's switch on.
     */
    public function isEnabled(ConnectionEntity $connection): bool
    {
        if (!ConnectionModuleGate::allows($connection, Module::Webhooks)) {
            return false;
        }
        foreach ($this->salesChannelIds($connection->getId()) as $salesChannelId) {
            if ($this->moduleConfig->isEnabled(Module::Webhooks, $salesChannelId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function events(ConnectionEntity $connection): array
    {
        $events = WebhookDefinition::CONTACT_EVENTS;
        if ($this->moduleConfig->isEnabled(Module::Crm) && ConnectionModuleGate::allows($connection, Module::Crm)) {
            array_push($events, ...WebhookDefinition::CRM_EVENTS);
        }

        return $events;
    }

    private function delete(ActiveCampaignClient $client, int $id): void
    {
        try {
            $client->webhooks()->delete($id);
        } catch (NotFoundException) {
            // already gone
        }
    }

    /**
     * @return list<string>
     */
    private function salesChannelIds(string $connectionId): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`sales_channel_id`)) FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = :id',
            ['id' => Uuid::fromHexToBytes($connectionId)],
        );

        return array_values(array_filter($ids, 'is_string'));
    }

    /**
     * @param array<string, mixed> $setup
     */
    private function store(string $connectionId, array $setup): void
    {
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `webhook_setup` = :setup WHERE `id` = :id',
            ['setup' => json_encode($setup, \JSON_THROW_ON_ERROR), 'id' => Uuid::fromHexToBytes($connectionId)],
        );
    }
}
