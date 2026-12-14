<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Url;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Storefront domain of a record in a sales channel: the domain with the record's language and
 * currency, else one with its language, else the channel's first domain. One query per batch.
 */
final readonly class StorefrontUrlResolver
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param list<string> $salesChannelIds hex ids
     */
    public function load(array $salesChannelIds): StorefrontDomains
    {
        $salesChannelIds = array_values(array_unique($salesChannelIds));
        if ($salesChannelIds === []) {
            return new StorefrontDomains([]);
        }

        /** @var list<array{id: string, channel: string, language: string, currency: string, url: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`sales_channel_id`)) AS `channel`, LOWER(HEX(`language_id`)) AS `language`,
                LOWER(HEX(`currency_id`)) AS `currency`, `url`
             FROM `sales_channel_domain` WHERE `sales_channel_id` IN (:channels) ORDER BY `created_at`, `url`',
            ['channels' => Uuid::fromHexToBytesList($salesChannelIds)],
            ['channels' => ArrayParameterType::BINARY],
        );

        return new StorefrontDomains($rows);
    }
}
