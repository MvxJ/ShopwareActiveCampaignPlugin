<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Settings;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeRegistry;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads the custom object switches by connection id (plain SQL, so payload builders depend on the id
 * only) and keeps them until the container is reset or a connection is written. Unknown stored types
 * are ignored.
 */
final class CustomObjectSettingsProvider implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, CustomObjectSettings> */
    private array $settings = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly CustomObjectTypeRegistry $types,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConnectionDefinition::ENTITY_NAME . '.written' => 'reset'];
    }

    public function forConnection(string $connectionId): CustomObjectSettings
    {
        if (isset($this->settings[$connectionId])) {
            return $this->settings[$connectionId];
        }
        $json = $this->connection->fetchOne('SELECT `custom_object_settings` FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($connectionId)]);
        $data = \is_string($json) ? json_decode($json, true) : null;
        $data = \is_array($data) ? array_intersect_key($data, $this->types->all()) : [];

        return $this->settings[$connectionId] = CustomObjectSettings::fromArray($data, array_keys($this->types->all()))['settings'];
    }

    public function reset(): void
    {
        $this->settings = [];
    }
}
