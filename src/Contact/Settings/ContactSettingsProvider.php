<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Settings;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Connection\Entity\PersonalDataOptions;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads the contact options by connection id (plain SQL, so payload builders depend on the id only)
 * and keeps them until the container is reset or a connection is written.
 */
final class ContactSettingsProvider implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, ContactSettings> */
    private array $settings = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConnectionDefinition::ENTITY_NAME . '.written' => 'reset'];
    }

    public function forConnection(string $connectionId): ContactSettings
    {
        if (isset($this->settings[$connectionId])) {
            return $this->settings[$connectionId];
        }

        $row = $this->connection->fetchAssociative(
            'SELECT `sync_guests`, `contact_note`, `contact_delete_mode`, `tag_prefix`, `default_tags`, `event_tags`, `personal_data` FROM `activecampaign_connection` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($connectionId)],
        );
        if ($row === false) {
            return new ContactSettings();
        }

        return $this->settings[$connectionId] = new ContactSettings(
            (bool) $row['sync_guests'],
            (bool) $row['contact_note'],
            ContactDeleteMode::tryFrom(\is_string($row['contact_delete_mode']) ? $row['contact_delete_mode'] : '') ?? ContactDeleteMode::Delete,
            \is_string($row['tag_prefix']) ? $row['tag_prefix'] : '',
            array_values(array_filter(self::json($row['default_tags']), static fn (mixed $tag): bool => \is_string($tag) && trim($tag) !== '')),
            self::json($row['event_tags']),
            PersonalDataOptions::fromArray(self::json($row['personal_data'])),
        );
    }

    /**
     * @return array<mixed>
     */
    private static function json(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($decoded) ? $decoded : [];
    }

    public function reset(): void
    {
        $this->settings = [];
    }
}
