<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Settings;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads the CRM options by connection id (plain SQL, so payload builders depend on the id only)
 * and keeps them until the container is reset or a connection is written. Invalid stored parts
 * fall back to their defaults.
 */
final class CrmSettingsProvider implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, CrmSettings> */
    private array $settings = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConnectionDefinition::ENTITY_NAME . '.written' => 'reset'];
    }

    public function forConnection(string $connectionId): CrmSettings
    {
        if (isset($this->settings[$connectionId])) {
            return $this->settings[$connectionId];
        }
        $json = $this->connection->fetchOne('SELECT `crm_settings` FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($connectionId)]);
        $data = \is_string($json) ? json_decode($json, true) : null;

        return $this->settings[$connectionId] = CrmSettings::fromArray(\is_array($data) ? $data : [])['settings'];
    }

    public function reset(): void
    {
        $this->settings = [];
    }
}
