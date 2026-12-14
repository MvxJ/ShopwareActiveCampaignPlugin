<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Schema;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Queues the schema provisioning whenever a connection with the custom objects module switched on and
 * at least one enabled type is written (type enabled, module switched on, credentials tested). The
 * handler sends nothing when every schema is up to date.
 */
final readonly class SchemaProvisioningTrigger implements EventSubscriberInterface
{
    public function __construct(
        private Connection $connection,
        private SyncDispatcher $dispatcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConnectionDefinition::ENTITY_NAME . '.written' => 'onWritten'];
    }

    public function onWritten(EntityWrittenEvent $event): void
    {
        $ids = array_values(array_filter($event->getIds(), \is_string(...)));
        if ($ids === []) {
            return;
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, `custom_object_settings` FROM `activecampaign_connection`
             WHERE `id` IN (:ids) AND `active` = 1 AND JSON_UNQUOTE(JSON_EXTRACT(`module_toggles`, \'$.customObjects\')) = \'true\'',
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY],
        );
        foreach ($rows as $row) {
            $settings = \is_string($row['custom_object_settings']) ? json_decode($row['custom_object_settings'], true) : null;
            $enabled = \is_array($settings) && array_filter($settings, static fn (mixed $type): bool => \is_array($type) && ($type['enabled'] ?? false) === true) !== [];
            if ($enabled && \is_string($row['id'])) {
                $this->dispatcher->dispatch(new ProvisionCustomObjectSchemaMessage($row['id']));
            }
        }
    }
}
