<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Finds the records of a person: every customer and newsletter recipient with the address (all sales
 * channels) and every order of those customers or placed with the address.
 */
final readonly class SubjectResolver
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function forCustomer(string $customerId): ?ErasureSubject
    {
        if (!Uuid::isValid($customerId)) {
            return null;
        }
        $email = $this->connection->fetchOne('SELECT `email` FROM `customer` WHERE `id` = ?', [Uuid::fromHexToBytes($customerId)]);

        return \is_string($email) && $email !== '' ? $this->forEmail($email, [strtolower($customerId)]) : null;
    }

    /**
     * @param list<string> $customerIds records that belong to the person in any case
     */
    public function forEmail(string $email, array $customerIds = []): ErasureSubject
    {
        $email = EmailHasher::normalize($email);
        $customerIds = array_values(array_unique([
            ...$customerIds,
            ...self::strings($this->connection->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `customer` WHERE `email` = ?', [$email])),
        ]));
        $recipientIds = self::strings($this->connection->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `newsletter_recipient` WHERE `email` = ?', [$email]));
        $orderIds = self::strings($this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(`order_id`)) FROM `order_customer`
             WHERE `version_id` = :live AND `order_version_id` = :live AND (`email` = :email OR `customer_id` IN (:customers))',
            [
                'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'email' => $email,
                'customers' => array_map(Uuid::fromHexToBytes(...), $customerIds),
            ],
            ['customers' => ArrayParameterType::BINARY],
        ));

        return new ErasureSubject([$email], $customerIds, $recipientIds, $orderIds);
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_filter($values, \is_string(...)));
    }
}
