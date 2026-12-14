<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Console\Input\InputInterface;

/**
 * The --connection option of the commands: one connection id, else every active connection.
 */
final class ConnectionOption
{
    /**
     * @return list<string>|null null for an invalid id
     */
    public static function ids(InputInterface $input, Connection $connection): ?array
    {
        $id = $input->getOption('connection');
        if ($id !== null) {
            return \is_string($id) && Uuid::isValid($id) ? [strtolower($id)] : null;
        }

        return array_values(array_filter(
            $connection->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `activecampaign_connection` WHERE `active` = 1 ORDER BY `created_at`'),
            'is_string',
        ));
    }

    private function __construct()
    {
    }
}
