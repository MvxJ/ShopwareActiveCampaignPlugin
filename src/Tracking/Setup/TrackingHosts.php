<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Setup;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Hosts of the sales channel domains of a connection (lowercase, without port and path, unique)
 * and the connection of a sales channel.
 */
final readonly class TrackingHosts
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return list<string>
     */
    public function forConnection(string $connectionId): array
    {
        $urls = $this->connection->fetchFirstColumn(
            'SELECT d.`url` FROM `sales_channel_domain` d
             INNER JOIN `activecampaign_connection_sales_channel` cs ON cs.`sales_channel_id` = d.`sales_channel_id`
             WHERE cs.`connection_id` = :id',
            ['id' => Uuid::fromHexToBytes($connectionId)],
        );

        return self::hosts(array_values(array_filter($urls, 'is_string')));
    }

    /**
     * @param list<string> $urls
     *
     * @return list<string>
     */
    public static function hosts(array $urls): array
    {
        $hosts = [];
        foreach ($urls as $url) {
            $host = parse_url(trim($url), \PHP_URL_HOST);
            if (\is_string($host) && $host !== '') {
                $hosts[] = strtolower(rtrim($host, '.'));
            }
        }
        $hosts = array_values(array_unique($hosts));
        sort($hosts);

        return $hosts;
    }

    /**
     * @param list<string> $salesChannelIds
     *
     * @return list<string> connection ids
     */
    public function connectionsOfSalesChannels(array $salesChannelIds): array
    {
        if ($salesChannelIds === []) {
            return [];
        }

        return array_values(array_filter($this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(`connection_id`)) FROM `activecampaign_connection_sales_channel` WHERE `sales_channel_id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($salesChannelIds)],
            ['ids' => \Doctrine\DBAL\ArrayParameterType::BINARY],
        ), 'is_string'));
    }
}
