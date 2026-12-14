<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingDefinition;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Stores the time of a field mapping change on its connection (`field_mapping_changed_at`); the
 * administration then offers to resynchronise the contacts. The connections are read before the
 * write (deletes lose them) and marked after it.
 */
final class FieldMappingChangeListener implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, string> binary connection id => binary */
    private array $pending = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PreWriteValidationEvent::class => 'collect',
            FieldMappingDefinition::ENTITY_NAME . '.written' => 'flush',
            FieldMappingDefinition::ENTITY_NAME . '.deleted' => 'flush',
        ];
    }

    public function collect(PreWriteValidationEvent $event): void
    {
        $ids = [];
        foreach ($event->getCommandsForEntity(FieldMappingDefinition::ENTITY_NAME) as $command) {
            $connectionId = $command->getPayload()['connection_id'] ?? null;
            if (\is_string($connectionId)) {
                $this->pending[$connectionId] = $connectionId;
            } elseif (\is_string($command->getPrimaryKey()['id'] ?? null)) {
                $ids[] = $command->getPrimaryKey()['id'];
            }
        }
        if ($ids === []) {
            return;
        }
        foreach ($this->connection->fetchFirstColumn(
            'SELECT DISTINCT `connection_id` FROM `' . FieldMappingDefinition::ENTITY_NAME . '` WHERE `id` IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::BINARY],
        ) as $connectionId) {
            if (\is_string($connectionId)) {
                $this->pending[$connectionId] = $connectionId;
            }
        }
    }

    public function flush(): void
    {
        if ($this->pending === []) {
            return;
        }
        $ids = array_values($this->pending);
        $this->pending = [];
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `field_mapping_changed_at` = :now WHERE `id` IN (:ids)',
            [
                'now' => $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                'ids' => $ids,
            ],
            ['ids' => ArrayParameterType::BINARY],
        );
    }

    public function clear(string $connectionId): void
    {
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `field_mapping_changed_at` = NULL WHERE `id` = ?',
            [hex2bin($connectionId)],
        );
    }

    public function reset(): void
    {
        $this->pending = [];
    }
}
