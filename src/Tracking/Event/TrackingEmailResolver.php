<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Event;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventOccurred;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * E-mail of the contact an event is about: the customer (registered or guest) or the order's
 * customer. One query.
 */
final readonly class TrackingEmailResolver
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function resolve(BusinessEventOccurred $event): ?string
    {
        if (!Uuid::isValid($event->subjectId)) {
            return null;
        }

        $email = match ($event->subject) {
            SyncEntity::Customer => $this->connection->fetchOne(
                'SELECT `email` FROM `customer` WHERE `id` = :id',
                ['id' => Uuid::fromHexToBytes($event->subjectId)],
            ),
            SyncEntity::Order => $this->connection->fetchOne(
                'SELECT `email` FROM `order_customer` WHERE `order_id` = :id AND `order_version_id` = :version',
                ['id' => Uuid::fromHexToBytes($event->subjectId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ),
            default => null,
        };

        return \is_string($email) && $email !== '' ? $email : null;
    }
}
