<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbound;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Finds the Shopware records of a webhook's contact: by the contact id stored in the sync state,
 * else by the e-mail address, always within the sales channels of the connection. The address of
 * the found record wins over the delivered one (e-mail changes in ActiveCampaign are not applied).
 * Webhooks never create records.
 */
final readonly class ContactRecordFinder
{
    public function __construct(
        private Connection $connection,
        private SyncStateStore $states,
    ) {
    }

    public function find(string $connectionId, ?string $remoteId, ?string $email): ?InboundContact
    {
        $channels = $this->connection->fetchFirstColumn(
            'SELECT `sales_channel_id` FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = :id',
            ['id' => Uuid::fromHexToBytes($connectionId)],
        );
        if ($channels === []) {
            return null;
        }

        $emails = [];
        if ($remoteId !== null) {
            foreach ($this->states->findByRemoteId($connectionId, RemoteType::Contact, $remoteId) as $state) {
                $table = $state->entity === SyncEntity::Customer ? 'customer' : 'newsletter_recipient';
                $found = $this->connection->fetchOne(
                    'SELECT LOWER(`email`) FROM `' . $table . '` WHERE `id` = :id',
                    ['id' => Uuid::fromHexToBytes($state->entityId)],
                );
                if (\is_string($found) && $found !== '') {
                    $emails[$found] = true;
                }
            }
        }
        if ($emails === [] && $email !== null) {
            $emails[mb_strtolower($email)] = true;
        }
        if ($emails === []) {
            return null;
        }
        $emails = array_map('strval', array_keys($emails));

        $customerIds = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `customer` WHERE LOWER(`email`) IN (:emails) AND `sales_channel_id` IN (:channels) ORDER BY `guest`, `created_at`',
            ['emails' => $emails, 'channels' => $channels],
            ['emails' => ArrayParameterType::STRING, 'channels' => ArrayParameterType::BINARY],
        );
        $recipients = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(nr.`id`)) AS `id`, LOWER(HEX(nr.`sales_channel_id`)) AS `channel`, LOWER(HEX(nr.`language_id`)) AS `language`, nr.`status`,
                (SELECT LOWER(HEX(c.`customer_group_id`)) FROM `customer` c
                 WHERE LOWER(c.`email`) = LOWER(nr.`email`) AND c.`sales_channel_id` = nr.`sales_channel_id` AND c.`guest` = 0 LIMIT 1) AS `customer_group`
             FROM `newsletter_recipient` nr
             WHERE LOWER(nr.`email`) IN (:emails) AND nr.`sales_channel_id` IN (:channels) ORDER BY nr.`created_at`',
            ['emails' => $emails, 'channels' => $channels],
            ['emails' => ArrayParameterType::STRING, 'channels' => ArrayParameterType::BINARY],
        );

        $contact = new InboundContact(
            $emails[0],
            array_values(array_filter($customerIds, 'is_string')),
            array_map(static fn (array $row): array => [
                'id' => self::str($row['id']),
                'salesChannelId' => self::str($row['channel']),
                'languageId' => \is_string($row['language']) && $row['language'] !== '' ? $row['language'] : null,
                'status' => \is_string($row['status']) ? $row['status'] : null,
                'customerGroupId' => \is_string($row['customer_group']) ? $row['customer_group'] : null,
            ], $recipients),
        );

        return $contact->isEmpty() ? null : $contact;
    }

    private static function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
